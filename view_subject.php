<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$subject_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($subject_id === 0) {
    header("Location: dashboard.php");
    exit();
}

// Fetch subject details
$subject_q = $conn->prepare("SELECT subject_name, weekly_goal_hours FROM subjects WHERE id = ? AND user_id = ?");
$subject_q->bind_param("ii", $subject_id, $user_id);
$subject_q->execute();
$result = $subject_q->get_result();
if ($result->num_rows === 0) {
    header("Location: dashboard.php"); // Not found or not owned
    exit();
}
$subject = $result->fetch_assoc();
$subject_q->close();

// Fetch time studied today
$today = date('Y-m-d');
$today_study_q = $conn->prepare("SELECT SUM(duration_seconds) as total FROM study_sessions WHERE subject_id = ? AND user_id = ? AND DATE(created_at) = ?");
$today_study_q->bind_param("iis", $subject_id, $user_id, $today);
$today_study_q->execute();
$today_result = $today_study_q->get_result()->fetch_assoc();
$time_today_seconds = $today_result['total'] ?? 0;
$today_study_q->close();

// Fetch all study sessions
$sessions_q = $conn->prepare("SELECT duration_seconds, created_at FROM study_sessions WHERE subject_id = ? AND user_id = ? ORDER BY created_at DESC");
$sessions_q->bind_param("ii", $subject_id, $user_id);
$sessions_q->execute();
$sessions_result = $sessions_q->get_result();

function format_duration($seconds) {
    if ($seconds < 60) return "$seconds sec";
    if ($seconds < 3600) return round($seconds / 60) . " min";
    return round($seconds / 3600, 1) . " hrs";
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View Subject</title>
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
    <main style="max-width: 800px;">
        <div class="dashboard-header">
            <h2><?= htmlspecialchars($subject['subject_name']) ?></h2>
            <p>Weekly Goal: <?= $subject['weekly_goal_hours'] ?> hours</p>
        </div>

        <div class="stat-card" style="margin-bottom: 2rem;">
             <p class="stat-value"><?= format_duration($time_today_seconds) ?></p>
             <p class="stat-label">Studied Today</p>
        </div>

        <div class="dashboard-section">
            <h3>Study History</h3>
            <div class="upcoming-list">
                <?php if ($sessions_result && $sessions_result->num_rows > 0): ?>
                    <?php while($session = $sessions_result->fetch_assoc()): ?>
                        <div class="upcoming-item">
                            <span><?= date("F j, Y, g:i a", strtotime($session['created_at'])) ?></span>
                            <strong><?= format_duration($session['duration_seconds']) ?></strong>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p>No study sessions have been recorded for this subject yet. <a href="study_timer.php">Start a session!</a></p>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>