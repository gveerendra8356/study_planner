<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$start_date = date('Y-m-d', strtotime('monday this week'));
$end_date = date('Y-m-d', strtotime('sunday this week'));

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
    $date = $_POST['task_date'];
    $stmt = $conn->prepare("INSERT INTO planner_tasks (user_id, task_description, task_date) VALUES (?, ?, ?)");
    if ($stmt === false) {
        die("Error preparing statement: " . htmlspecialchars($conn->error));
    }
    $stmt->bind_param("iss", $user_id, $desc, $date);
    $stmt->execute();
    $stmt->close();
    header("Location: weekly_planner.php");
    exit();
}

// Fetch Overdue Items
$overdue_items = [];
$q_overdue1 = $conn->query("SELECT id, task_description as title, task_date as date, status, 'Task' as type FROM planner_tasks WHERE user_id = $user_id AND task_date < '$start_date' AND status = 'pending'");
if($q_overdue1) while($row = $q_overdue1->fetch_assoc()) $overdue_items[] = $row;

$q_overdue2 = $conn->query("SELECT id, title, due_date as date, status, 'Assignment' as type FROM assignments WHERE user_id = $user_id AND due_date < '$start_date' AND status = 'pending'");
if($q_overdue2) while($row = $q_overdue2->fetch_assoc()) $overdue_items[] = $row;

$q_overdue3 = $conn->query("SELECT id, title, test_date as date, status, 'Test' as type FROM tests WHERE user_id = $user_id AND test_date < '$start_date' AND status = 'pending'");
if($q_overdue3) while($row = $q_overdue3->fetch_assoc()) $overdue_items[] = $row;

usort($overdue_items, function($a, $b) { return strtotime($a['date']) - strtotime($b['date']); });

// Fetch Items
$items = [];
$q1 = $conn->query("SELECT id, task_description as title, task_date as date, status, 'Task' as type FROM planner_tasks WHERE user_id = $user_id AND task_date BETWEEN '$start_date' AND '$end_date'");
if($q1) while($row = $q1->fetch_assoc()) $items[] = $row;

$q2 = $conn->query("SELECT id, title, due_date as date, status, 'Assignment' as type FROM assignments WHERE user_id = $user_id AND due_date BETWEEN '$start_date' AND '$end_date'");
if($q2) while($row = $q2->fetch_assoc()) $items[] = $row;

$q3 = $conn->query("SELECT id, title, test_date as date, status, 'Test' as type FROM tests WHERE user_id = $user_id AND test_date BETWEEN '$start_date' AND '$end_date'");
if($q3) while($row = $q3->fetch_assoc()) $items[] = $row;

// Sort by date
usort($items, function($a, $b) { return strtotime($a['date']) - strtotime($b['date']); });

// Calculate Progress
$total = count($items) + count($overdue_items);
$completed_count = 0;
foreach($items as $item) if ($item['status'] == 'completed') $completed_count++;
$percent = $total > 0 ? round(($completed_count / $total) * 100) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Weekly Planner</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Weekly Planner</h1>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="daily_planner.php">Daily</a></li>
                <li><a href="weekly_planner.php">Weekly</a></li>
                <li><a href="monthly_planner.php">Monthly</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </nav>
    </header>

    <main style="max-width: 800px;">
        <h2>Week of <?= $start_date ?></h2>

        <div class="progress-container">
            <div class="progress-bar" style="width: <?= $percent ?>%"></div>
        </div>

        <div class="dashboard-section">
            <h3>Add a Task</h3>
            <form method="POST" action="">
                <input type="text" name="task_description" required placeholder="Add a task for this week...">
                <input type="date" name="task_date" required min="<?= $start_date ?>" max="<?= $end_date ?>">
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
                            </div>
                            <form method="POST">
                                <input type="hidden" name="toggle_id" value="<?= $item['id'] ?>">
                                <input type="hidden" name="toggle_type" value="<?= $item['type'] ?>">
                                <input type="hidden" name="current_status" value="<?= $item['status'] ?>">
                                <button type="submit">Mark Done</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
                <hr style="margin: 2rem 0; border: 1px solid var(--bg-color);">
            <?php endif; ?>

            <h3>This Week's Schedule</h3>
            <?php if (empty($items)): ?>
                <p>No tasks scheduled for this week.
                    <?php if (empty($overdue_items)): ?>
                        Add a task above to get started.
                    <?php endif; ?>
                </p>
            <?php else: ?>
                <?php foreach ($items as $item): ?>
                    <div class="task-item <?= $item['status'] == 'completed' ? 'completed' : '' ?>" 
                         style="border-left-color: <?= $item['type'] == 'Test' ? 'var(--warning)' : ($item['type'] == 'Assignment' ? 'var(--primary-color)' : 'var(--success)') ?>;">
                        
                        <div style="text-align:left; flex-grow: 1;">
                            <strong><?= htmlspecialchars($item['title']) ?></strong>
                            <br>
                            <span style="font-size:0.8em; color:gray;"><?= $item['type'] ?> - <?= $item['date'] ?></span>
                        </div>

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
    </main>
</body>
</html>