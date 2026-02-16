<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$message = "";
$error = "";
$subject_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($subject_id === 0) {
    header("Location: settings.php");
    exit();
}

// Auto-fix: Ensure 'monthly_goal' column exists in subjects
$check_col = $conn->query("SHOW COLUMNS FROM subjects LIKE 'monthly_goal'");
if ($check_col && $check_col->num_rows == 0) {
    $conn->query("ALTER TABLE subjects ADD COLUMN monthly_goal TEXT NULL");
}

// Handle Update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['subject_id'])) {
    $subject_id_to_update = intval($_POST['subject_id']);
    $subject_name = trim($_POST['subject_name']);
    $weekly_goal = intval($_POST['weekly_goal']);
    $priority = $_POST['priority'];
    $monthly_goal = isset($_POST['monthly_goal']) ? trim($_POST['monthly_goal']) : '';

    // Check ownership and that we are updating the correct subject
    if ($subject_id_to_update === $subject_id) {
        $stmt = $conn->prepare("UPDATE subjects SET subject_name = ?, weekly_goal_hours = ?, priority = ?, monthly_goal = ? WHERE id = ? AND user_id = ?");
        $stmt->bind_param("sisssi", $subject_name, $weekly_goal, $priority, $monthly_goal, $subject_id_to_update, $user_id);
        if ($stmt->execute()) {
            $message = "Subject updated successfully! <a href='settings.php'>Back to settings</a>.";
        } else {
            $error = "Error updating subject.";
        }
        $stmt->close();
    } else {
        $error = "An error occurred.";
    }
}

// Fetch current subject details
$subject_q = $conn->prepare("SELECT subject_name, weekly_goal_hours, priority, monthly_goal FROM subjects WHERE id = ? AND user_id = ?");
$subject_q->bind_param("ii", $subject_id, $user_id);
$subject_q->execute();
$result = $subject_q->get_result();
if ($result->num_rows === 0) {
    // Subject not found or doesn't belong to user
    header("Location: settings.php");
    exit();
}
$subject = $result->fetch_assoc();
$subject_q->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Subject</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Student Planner</h1>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </nav>
    </header>
    <main>
        <div class="form-section">
            <h2>Edit Subject</h2>
            <?php if ($message): ?>
                <div class="success-message"><?= $message ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="error-message"><?= $error ?></div>
            <?php endif; ?>
            <form method="POST" action="edit_subject.php?id=<?= $subject_id ?>" style="background: none; padding: 0; box-shadow: none; margin: 0; max-width: 100%;">
                <input type="hidden" name="subject_id" value="<?= $subject_id ?>">
                <label for="subject_name">Subject Name</label>
                <input type="text" id="subject_name" name="subject_name" required value="<?= htmlspecialchars($subject['subject_name']) ?>">
                <label for="weekly_goal">Weekly Study Goal (Hours)</label>
                <input type="number" id="weekly_goal" name="weekly_goal" required value="<?= $subject['weekly_goal_hours'] ?>" min="1">
                <label>Priority</label>
                
                <label for="monthly_goal">Monthly Goal</label>
                <textarea id="monthly_goal" name="monthly_goal" placeholder="What do you want to achieve this month?" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 4px; margin-bottom: 15px; font-family: inherit;"><?= htmlspecialchars($subject['monthly_goal'] ?? '') ?></textarea>

                <select name="priority" style="width: 100%; padding: 10px; margin-bottom: 15px;">
                    <option value="High" <?= $subject['priority'] == 'High' ? 'selected' : '' ?>>High</option>
                    <option value="Medium" <?= $subject['priority'] == 'Medium' ? 'selected' : '' ?>>Medium</option>
                    <option value="Low" <?= $subject['priority'] == 'Low' ? 'selected' : '' ?>>Low</option>
                </select>
                <button type="submit">Update Subject</button>
            </form>
        </div>
    </main>
</body>
</html>