<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$today = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');

// Auto-fix: Ensure 'priority' column exists in planner_tasks
$check_col = $conn->query("SHOW COLUMNS FROM planner_tasks LIKE 'priority'");
if ($check_col && $check_col->num_rows == 0) {
    $conn->query("ALTER TABLE planner_tasks ADD COLUMN priority ENUM('High', 'Medium', 'Low') DEFAULT 'Medium'");
}

// Handle Status Toggle
if (isset($_POST['toggle_id'])) {
    $id = $_POST['toggle_id'];
    $type = $_POST['toggle_type'];
    $current_status = $_POST['current_status'];
    $new_status = ($current_status == 'pending') ? 'completed' : 'pending';
    
    $table = '';
    if ($type == 'Task') $table = 'planner_tasks';
    elseif ($type == 'Assignment') $table = 'assignments';
    elseif ($type == 'Test') $table = 'tests';
    
    if ($table) {
        $stmt = $conn->prepare("UPDATE $table SET status = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("sii", $new_status, $id, $user_id);
        $stmt->execute();
    }
}

// Handle Adding New Task
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['task_description'])) {
    $desc = $_POST['task_description'];
    $priority = $_POST['priority'];
    $stmt = $conn->prepare("INSERT INTO planner_tasks (user_id, task_description, task_date, priority) VALUES (?, ?, ?, ?)");
    if ($stmt === false) {
        die("Error preparing statement: " . htmlspecialchars($conn->error));
    }
    $stmt->bind_param("isss", $user_id, $desc, $today, $priority);
    $stmt->execute();
    $stmt->close();
    header("Location: daily_planner.php");
    exit();
}

// Fetch Overdue Items
$overdue_items = [];
$q_overdue1 = $conn->query("SELECT id, task_description as title, task_date as date, status, priority, 'Task' as type FROM planner_tasks WHERE user_id = $user_id AND task_date < '$today' AND status = 'pending'");
if($q_overdue1) while($row = $q_overdue1->fetch_assoc()) $overdue_items[] = $row;

$q_overdue2 = $conn->query("SELECT id, title, due_date as date, status, 'Medium' as priority, 'Assignment' as type FROM assignments WHERE user_id = $user_id AND due_date < '$today' AND status = 'pending'");
if($q_overdue2) while($row = $q_overdue2->fetch_assoc()) $overdue_items[] = $row;

$q_overdue3 = $conn->query("SELECT id, title, test_date as date, status, 'High' as priority, 'Test' as type FROM tests WHERE user_id = $user_id AND test_date < '$today' AND status = 'pending'");
if($q_overdue3) while($row = $q_overdue3->fetch_assoc()) $overdue_items[] = $row;

usort($overdue_items, function($a, $b) { return strtotime($a['date']) - strtotime($b['date']); });

// Fetch Items for Today
$items = [];

$q1 = $conn->query("SELECT id, task_description as title, task_date as date, status, priority, 'Task' as type FROM planner_tasks WHERE user_id = $user_id AND task_date = '$today'");
if($q1) while($row = $q1->fetch_assoc()) $items[] = $row;

$q2 = $conn->query("SELECT id, title, due_date as date, status, 'Assignment' as type FROM assignments WHERE user_id = $user_id AND due_date = '$today'");
if($q2) while($row = $q2->fetch_assoc()) $items[] = $row;

$q3 = $conn->query("SELECT id, title, test_date as date, status, 'Test' as type FROM tests WHERE user_id = $user_id AND test_date = '$today'");
if($q3) while($row = $q3->fetch_assoc()) $items[] = $row;

// Sort items: High Priority first, then others
usort($items, function($a, $b) {
    $prioOrder = ['High' => 3, 'Medium' => 2, 'Low' => 1];
    $pa = isset($a['priority']) ? $prioOrder[$a['priority']] : 2; // Default Medium for non-tasks
    $pb = isset($b['priority']) ? $prioOrder[$b['priority']] : 2;
    return $pb - $pa; // Descending order
});

// Calculate Progress
$total = count($items) + count($overdue_items);
$completed_count = 0;
foreach($items as $item) {
    if ($item['status'] == 'completed') $completed_count++;
}
$percent = $total > 0 ? round(($completed_count / $total) * 100) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Daily Planner</title>
    <link rel="stylesheet" href="styles.css">
    <script src="script.js" defer></script>
</head>
<body>
    <header>
        <h1>Daily Planner</h1>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="daily_planner.php">Daily</a></li>
                <li><a href="ai_planner.php">AI Assistant</a></li>
                <li><a href="weekly_planner.php">Weekly</a></li>
                <li><a href="monthly_planner.php">Monthly</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="logout.php">Logout</a></li>
                <li>
                    <div class="theme-switch-wrapper">
                        <label class="theme-switch" for="theme-toggle">
                            <input type="checkbox" id="theme-toggle" />
                            <div class="slider round"></div>
                        </label>
                    </div>
                </li>
            </ul>
        </nav>
    </header>

    <main style="max-width: 800px;">
        <h2>Schedule for <?= date("F j, Y", strtotime($today)) ?></h2>

        <!-- Progress Bar -->
        <div class="progress-container">
            <div class="progress-bar" style="width: <?= $percent ?>%"></div>
        </div>
        <div class="dashboard-section">
        <h3>Add a Task</h3>

        <!-- Add Task -->
        <form method="POST" action="">
            <div style="display: flex; gap: 10px;">
                <input type="text" name="task_description" required placeholder="Add a new task for today..." style="flex-grow: 1;">
                <select name="priority" style="width: auto; margin-bottom: 1.5rem;">
                    <option value="High">High Priority</option>
                    <option value="Medium" selected>Medium</option>
                    <option value="Low">Low</option>
                </select>
            </div>
            <button type="submit">Add Task</button>
        </form>

        </div>

        <div class="dashboard-section">
        <?php if (!empty($overdue_items)): ?>
            <h3 style="color: var(--danger);">Overdue Tasks</h3>
            <div>
                <?php foreach ($overdue_items as $item): ?>
                    <div class="task-item" style="border-left-color: var(--danger);">
                        <div style="text-align:left; flex-grow: 1;">
                            <strong><?= htmlspecialchars($item['title']) ?></strong>
                            <br>
                            <span style="font-size:0.8em; color:gray;"><?= $item['type'] ?> - (Due: <?= $item['date'] ?>)</span>
                            <?php if(isset($item['priority'])): ?>
                                <span class="badge badge-<?= strtolower($item['priority']) ?>" style="font-size: 0.7em; padding: 2px 6px; border-radius: 4px; margin-left: 5px;"><?= $item['priority'] ?></span>
                            <?php endif; ?>
                        </div>
                        <form method="POST">
                            <input type="hidden" name="toggle_id" value="<?= $item['id'] ?>">
                            <input type="hidden" name="toggle_type" value="<?= $item['type'] ?>">
                            <input type="hidden" name="current_status" value="<?= $item['status'] ?>">
                            <button type="submit">
                                Mark Done
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
            <hr style="margin: 2rem 0; border: 1px solid var(--bg-color);">
        <?php endif; ?>

        <h3>Today's Tasks</h3>
        <!-- Task List -->
        <div>
            <?php if (empty($items)): ?>
                <p>No tasks scheduled for today.
                    <?php if (empty($overdue_items)): ?>
                        Enjoy your day!
                    <?php else: ?>
                        Focus on your overdue tasks.
                    <?php endif; ?>
                </p>
            <?php else: ?>
                <?php foreach ($items as $item): ?>
                    <div class="task-item <?= $item['status'] == 'completed' ? 'completed' : '' ?>" 
                         style="border-left-color: <?= isset($item['priority']) && $item['priority'] == 'High' ? 'var(--danger)' : ($item['type'] == 'Test' ? 'var(--warning)' : 'var(--success)') ?>;">
                        
                        <div style="text-align:left; flex-grow: 1;">
                            <strong><?= htmlspecialchars($item['title']) ?></strong>
                            <br>
                            <span style="font-size:0.8em; color:gray;"><?= $item['type'] ?></span>
                            <?php if(isset($item['priority'])): ?>
                                <span class="badge badge-<?= strtolower($item['priority']) ?>" style="font-size: 0.7em; padding: 2px 6px; border-radius: 4px; margin-left: 5px;"><?= $item['priority'] ?></span>
                            <?php endif; ?>
                        </div>

                        <?php if($item['type'] == 'Task'): ?>
                            <a href="edit_task.php?id=<?= $item['id'] ?>" style="margin-right: 10px; text-decoration: none; color: var(--primary-color);">✏️</a>
                        <?php endif; ?>

                        <form method="POST">
                            <input type="hidden" name="toggle_id" value="<?= $item['id'] ?>">
                            <input type="hidden" name="toggle_type" value="<?= $item['type'] ?>">
                            <input type="hidden" name="current_status" value="<?= $item['status'] ?>">
                            <button type="submit">
                                <?= $item['status'] == 'pending' ? 'Mark Done' : 'Undo' ?>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        </div>
    </main>
</body>
</html>