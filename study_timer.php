<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$subjects = $conn->query("SELECT * FROM subjects WHERE user_id = $user_id");

// Fetch today's study totals per subject
$today = date('Y-m-d');
$stats = [];
$stats_q = $conn->query("
    SELECT s.id, s.subject_name, s.weekly_goal_hours, 
    COALESCE(SUM(ss.duration_seconds), 0) as today_seconds 
    FROM subjects s 
    LEFT JOIN study_sessions ss ON s.id = ss.subject_id AND DATE(ss.created_at) = '$today'
    WHERE s.user_id = $user_id 
    GROUP BY s.id
");

while($row = $stats_q->fetch_assoc()) {
    $stats[$row['id']] = $row;
}
$json_stats = json_encode($stats);

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $subject_id = $_POST['subject_id'];
    $duration = $_POST['duration']; // in seconds

    $stmt = $conn->prepare("INSERT INTO study_sessions (user_id, subject_id, duration_seconds) VALUES (?, ?, ?)");
    $stmt->bind_param("iii", $user_id, $subject_id, $duration);
    $stmt->execute();
    $message = "Great job! Session saved.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Study Timer</title>
    <link rel="stylesheet" href="styles.css">
    <script>
        let timer;
        let seconds = 0;
        let isRunning = false;
        let mode = 'stopwatch'; // 'stopwatch' or 'pomodoro'
        let pomodoroDuration = 25 * 60; // 25 minutes

        function formatTime(sec) {
            let hrs = Math.floor(sec / 3600);
            let min = Math.floor((sec % 3600) / 60);
            let s = sec % 60;
            return [hrs, min, s].map(v => v < 10 ? "0" + v : v).join(":");
        }
        
        const subjectStats = <?= $json_stats ?>;

        function updateSubjectInfo() {
            const select = document.querySelector('select[name="subject_id"]');
            const subjectId = select.value;
            const infoDiv = document.getElementById('subject-info');
            const progressBar = document.getElementById('daily-progress');
            
            if (subjectStats[subjectId]) {
                const seconds = parseInt(subjectStats[subjectId].today_seconds);
                const goalHours = parseInt(subjectStats[subjectId].weekly_goal_hours) / 7; // Daily goal approx
                const goalSeconds = goalHours * 3600;
                const percent = goalSeconds > 0 ? Math.min(100, (seconds / goalSeconds) * 100) : 0;
                
                infoDiv.innerHTML = `<strong>Studied Today:</strong> ${formatTime(seconds)}`;
                progressBar.style.width = percent + "%";
            }
        }

        function setMode(newMode) {
            if (isRunning) return; // Prevent changing while running
            mode = newMode;
            if (mode === 'pomodoro') {
                seconds = pomodoroDuration;
                document.getElementById("display").innerText = formatTime(seconds);
                document.getElementById("mode-label").innerText = "Pomodoro Mode (25m)";
            } else {
                seconds = 0;
                document.getElementById("display").innerText = "00:00:00";
                document.getElementById("mode-label").innerText = "Stopwatch Mode";
            }
        }

        function startTimer() {
            if (!isRunning) {
                isRunning = true;
                timer = setInterval(() => {
                    if (mode === 'pomodoro') {
                        if (seconds > 0) seconds--;
                        else stopTimer(); // Auto-stop when done
                    } else {
                        seconds++;
                    }
                    document.getElementById("display").innerText = formatTime(seconds);
                }, 1000);
                document.getElementById("startBtn").style.display = "none";
                document.getElementById("stopBtn").style.display = "inline-block";
            }
        }

        function stopTimer() {
            if (isRunning) {
                clearInterval(timer);
                isRunning = false;
                
                // Calculate duration to save
                let durationToSave = (mode === 'pomodoro') ? (pomodoroDuration - seconds) : seconds;
                if (durationToSave < 0) durationToSave = 0;

                document.getElementById("durationInput").value = durationToSave;
                document.getElementById("timerForm").submit();
            }
        }
        window.onload = updateSubjectInfo;
    </script>
</head>
<body>
    <header>
        <h1>Focus Mode</h1>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="daily_planner.php">Daily</a></li>
                <li><a href="ai_planner.php">AI Assistant</a></li>
                <li><a href="weekly_planner.php">Weekly</a></li>
                <li><a href="monthly_planner.php">Monthly</a></li>
                <li><a href="study_timer.php">Study Timer</a></li>
                <li><a href="settings.php">Settings</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </nav>
    </header>

    <main>
        <h2>Focus Mode</h2>
        <div class="dashboard-section" style="max-width: 500px; text-align: center;">
            <h3 id="mode-label">Study Timer</h3>
            <p style="opacity: 0.8;">Select a subject, start the timer, and focus. Your session will be saved automatically.</p>

            <form id="timerForm" method="POST" action="">
                <select name="subject_id" onchange="updateSubjectInfo()" required style="width: 100%; padding: 12px 15px; margin-bottom: 20px; border: 2px solid #eee; border-radius: 8px; font-family: inherit; font-size: 14px;">
                    <?php if ($subjects && $subjects->num_rows > 0): ?>
                        <?php while ($sub = $subjects->fetch_assoc()): ?>
                            <option value="<?= $sub['id'] ?>"><?= htmlspecialchars($sub['subject_name']) ?></option>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <option value="" disabled>Please add a subject first</option>
                    <?php endif; ?>
                </select>
                
                <div style="margin-bottom: 20px; text-align: left; background: #f9f9f9; padding: 10px; border-radius: 8px;">
                    <div id="subject-info">Select a subject</div>
                    <div class="progress-container" style="margin-top: 5px; height: 8px;"><div id="daily-progress" class="progress-bar" style="width: 0%"></div></div>
                </div>

                <div id="display" class="timer-display">00:00:00</div>
                <input type="hidden" name="duration" id="durationInput">
            </form>
            
            <div style="margin-bottom: 15px;">
                <button onclick="setMode('stopwatch')" style="background: #eee; color: #333; margin-right: 5px;">⏱️ Stopwatch</button>
                <button onclick="setMode('pomodoro')" style="background: #ff6b6b; color: white;">🍅 Pomodoro</button>
            </div>

            <button id="startBtn" onclick="startTimer()">Start Studying</button>
            <button id="stopBtn" onclick="stopTimer()" style="display:none; background: #e53935;">Stop & Save</button>
            <?php if (isset($message)): ?>
                <div class="success-message" style="margin-top: 20px;"><?= $message ?></div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>