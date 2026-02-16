<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$type = isset($_GET['type']) ? $_GET['type'] : '';

if ($id === 0 || empty($type)) {
    header("Location: dashboard.php");
    exit();
}

// Handle Status Toggle
if (isset($_POST['toggle_status'])) {
    $table = '';
    if ($type == 'Task') $table = 'planner_tasks';
    elseif ($type == 'Assignment') $table = 'assignments';
    elseif ($type == 'Test') $table = 'tests';

    if ($table) {
        $current_status = $_POST['current_status'];
        $new_status = ($current_status == 'pending') ? 'completed' : 'pending';
        $stmt = $conn->prepare("UPDATE $table SET status = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("sii", $new_status, $id, $user_id);
        $stmt->execute();
        // Refresh to show new status
        header("Location: view_task.php?id=$id&type=$type");
        exit();
    }
}

// Fetch Details
$item = null;
if ($type == 'Task') {
    $stmt = $conn->prepare("SELECT task_description as title, task_date as date, status, priority FROM planner_tasks WHERE id = ? AND user_id = ?");
} elseif ($type == 'Assignment') {
    $stmt = $conn->prepare("SELECT title, due_date as date, status, 'Medium' as priority FROM assignments WHERE id = ? AND user_id = ?");
} elseif ($type == 'Test') {
    $stmt = $conn->prepare("SELECT title, test_date as date, status, 'High' as priority FROM tests WHERE id = ? AND user_id = ?");
}

if (isset($stmt)) {
    $stmt->bind_param("ii", $id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $item = $result->fetch_assoc();
}

if (!$item) {
    echo "Item not found.";
    exit();
}

$progress_percent = ($item['status'] == 'completed') ? 100 : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Task Progress</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Task Progress</h1>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="daily_planner.php">Daily</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </nav>
    </header>
    <main style="max-width: 600px;">
        <div class="dashboard-section">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
                <span class="badge-medium"><?= htmlspecialchars($type) ?></span>
                <span class="badge-<?= strtolower($item['priority'] ?? 'medium') ?>"><?= htmlspecialchars($item['priority'] ?? 'Medium') ?> Priority</span>
            </div>
            
            <h2><?= htmlspecialchars($item['title']) ?></h2>
            <p style="color: var(--secondary-text); margin-bottom: 30px;">
                Scheduled for: <strong><?= date('F j, Y', strtotime($item['date'])) ?></strong>
            </p>

            <h3>Progress</h3>
            <div class="progress-container" style="height: 20px; margin-bottom: 10px;">
                <div class="progress-bar" style="width: <?= $progress_percent ?>%; transition: width 0.5s;"></div>
            </div>
            <p style="text-align: right; margin-bottom: 30px;"><?= $item['status'] == 'completed' ? 'Completed' : 'Pending' ?></p>

            <form method="POST">
                <input type="hidden" name="toggle_status" value="1">
                <input type="hidden" name="current_status" value="<?= $item['status'] ?>">
                <button type="submit" style="width: 100%; padding: 15px; font-size: 1.1em; background: <?= $item['status'] == 'pending' ? 'var(--success)' : 'var(--warning)' ?>">
                    <?= $item['status'] == 'pending' ? '✅ Mark as Completed' : '↩️ Mark as Pending' ?>
                </button>
            </form>

            <?php if ($type == 'Task'): ?>
                <div style="margin-top: 15px; text-align: center;">
                    <a href="edit_task.php?id=<?= $id ?>" style="color: var(--secondary-text); text-decoration: underline;">Edit Task Details</a>
                </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>