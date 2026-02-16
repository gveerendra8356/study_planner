<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$task_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$message = "";
$error = "";

if ($task_id === 0) {
    header("Location: dashboard.php");
    exit();
}

// Handle Update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_task'])) {
    $description = trim($_POST['task_description']);
    $date = $_POST['task_date'];
    $priority = $_POST['priority'];
    $status = $_POST['status'];
    $subject_id = !empty($_POST['subject_id']) ? intval($_POST['subject_id']) : NULL;

    $stmt = $conn->prepare("UPDATE planner_tasks SET task_description = ?, task_date = ?, priority = ?, status = ?, subject_id = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ssssiii", $description, $date, $priority, $status, $subject_id, $task_id, $user_id);
    
    if ($stmt->execute()) {
        $message = "Task updated successfully.";
    } else {
        $error = "Error updating task.";
    }
    $stmt->close();
}

// Handle Delete
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_task'])) {
    $stmt = $conn->prepare("DELETE FROM planner_tasks WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $task_id, $user_id);
    if ($stmt->execute()) {
        header("Location: dashboard.php");
        exit();
    } else {
        $error = "Error deleting task.";
    }
    $stmt->close();
}

// Fetch Task Details
$stmt = $conn->prepare("SELECT * FROM planner_tasks WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $task_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    header("Location: dashboard.php");
    exit();
}
$task = $result->fetch_assoc();
$stmt->close();

// Fetch Subjects for Dropdown
$subjects = $conn->query("SELECT id, subject_name FROM subjects WHERE user_id = $user_id");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Task</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Student Planner</h1>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="daily_planner.php">Daily</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </nav>
    </header>
    <main>
        <div class="form-section">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
                <h2>Edit Task</h2>
                <a href="dashboard.php" style="font-size: 0.9em;">&larr; Back to Dashboard</a>
            </div>
            
            <?php if ($message): ?><div class="success-message"><?= $message ?></div><?php endif; ?>
            <?php if ($error): ?><div class="error-message"><?= $error ?></div><?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="update_task" value="1">
                <label>Task Description</label>
                <input type="text" name="task_description" required value="<?= htmlspecialchars($task['task_description']) ?>">
                <label>Date</label>
                <input type="date" name="task_date" required value="<?= $task['task_date'] ?>">
                <label>Priority</label>
                <select name="priority">
                    <option value="High" <?= $task['priority'] == 'High' ? 'selected' : '' ?>>High</option>
                    <option value="Medium" <?= $task['priority'] == 'Medium' ? 'selected' : '' ?>>Medium</option>
                    <option value="Low" <?= $task['priority'] == 'Low' ? 'selected' : '' ?>>Low</option>
                </select>
                <label>Status</label>
                <select name="status">
                    <option value="pending" <?= $task['status'] == 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="completed" <?= $task['status'] == 'completed' ? 'selected' : '' ?>>Completed</option>
                </select>
                <label>Related Subject (Optional)</label>
                <select name="subject_id">
                    <option value="">-- None --</option>
                    <?php if ($subjects): while($sub = $subjects->fetch_assoc()): ?>
                        <option value="<?= $sub['id'] ?>" <?= $task['subject_id'] == $sub['id'] ? 'selected' : '' ?>><?= htmlspecialchars($sub['subject_name']) ?></option>
                    <?php endwhile; endif; ?>
                </select>
                <button type="submit">Update Task</button>
            </form>
            <hr style="margin: 30px 0; border: 0; border-top: 1px solid var(--border-color);">
            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this task?');" style="background:none; padding:0; box-shadow:none;">
                <input type="hidden" name="delete_task" value="1">
                <button type="submit" style="background: var(--danger); width: auto;">Delete Task</button>
            </form>
        </div>
    </main>
</body>
</html>