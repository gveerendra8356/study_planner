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

// Handle Deletion
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_subject_id'])) {
    $subject_id_to_delete = $_POST['delete_subject_id'];

    // To maintain data integrity, we should also delete related study sessions.
    $delete_sessions = $conn->prepare("DELETE FROM study_sessions WHERE subject_id = ? AND user_id = ?");
    $delete_sessions->bind_param("ii", $subject_id_to_delete, $user_id);
    $delete_sessions->execute();
    $delete_sessions->close();

    $stmt = $conn->prepare("DELETE FROM subjects WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $subject_id_to_delete, $user_id);
    if ($stmt->execute()) {
        $message = "Subject and all its study data have been deleted successfully.";
    } else {
        $error = "Error deleting subject.";
    }
    $stmt->close();
}

// Fetch subjects
$subjects_q = $conn->query("SELECT id, subject_name, weekly_goal_hours FROM subjects WHERE user_id = $user_id ORDER BY subject_name");

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Settings - Manage Subjects</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Student Planner</h1>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="daily_planner.php">Daily</a></li>
                <li><a href="weekly_planner.php">Weekly</a></li>
                <li><a href="monthly_planner.php">Monthly</a></li>
                <li><a href="study_timer.php">Study Timer</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </nav>
    </header>
    <main>
        <div class="dashboard-header">
            <h2>Settings</h2>
            <p>Manage your application and profile settings.</p>
        </div>

        <div class="settings-layout">
            <div class="settings-menu-column">
                <div class="dashboard-section">
                    <h3>Account</h3>
                    <div class="settings-list">
                        <div class="setting-item">
                            <div class="details">
                                <strong>Profile</strong><br>
                                <span style="opacity: 0.7; font-size: 0.9em;">Update your personal information and password.</span>
                            </div>
                            <div class="actions">
                                <a href="profile.php" class="view-btn">Manage</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="settings-content-column">
                <div class="dashboard-section">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                        <h3>Manage Subjects</h3>
                        <a href="add_subject.php"><button>Add Subject</button></a>
                    </div>
                    <?php if ($message): ?><div class="success-message"><?= $message ?></div><?php endif; ?>
                    <?php if ($error): ?><div class="error-message"><?= $error ?></div><?php endif; ?>

                    <div class="settings-list">
                        <?php if ($subjects_q && $subjects_q->num_rows > 0): ?>
                            <?php while($subject = $subjects_q->fetch_assoc()): ?>
                                <div class="setting-item">
                                    <div class="details">
                                        <strong><?= htmlspecialchars($subject['subject_name']) ?></strong><br>
                                        <span style="opacity: 0.7; font-size: 0.9em;">Goal: <?= $subject['weekly_goal_hours'] ?> hours/week</span>
                                    </div>
                                    <div class="actions">
                                        <a href="view_subject.php?id=<?= $subject['id'] ?>" class="view-btn">View</a>
                                        <a href="edit_subject.php?id=<?= $subject['id'] ?>" class="edit-btn">Edit</a>
                                        <form method="POST" onsubmit="return confirm('Are you sure you want to delete this subject? This action cannot be undone.');">
                                            <input type="hidden" name="delete_subject_id" value="<?= $subject['id'] ?>">
                                            <button type="submit" class="delete-btn">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <p>You haven't added any subjects yet. Click "Add Subject" to get started.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
</body>
</html>