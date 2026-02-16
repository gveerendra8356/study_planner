<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$today = date('Y-m-d');
$start_of_week = date('Y-m-d', strtotime('monday this week'));

// Auto-fix: Ensure 'subject_id' column exists in planner_tasks
$check_sub_col = $conn->query("SHOW COLUMNS FROM planner_tasks LIKE 'subject_id'");
if ($check_sub_col && $check_sub_col->num_rows == 0) {
    $conn->query("ALTER TABLE planner_tasks ADD COLUMN subject_id INT NULL");
    // Try to add FK, suppress error if fails (e.g. if subjects table is empty/incompatible)
    $conn->query("ALTER TABLE planner_tasks ADD CONSTRAINT fk_planner_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL");
}

// Auto-fix: Ensure 'priority' column exists in planner_tasks
$check_col = $conn->query("SHOW COLUMNS FROM planner_tasks LIKE 'priority'");
if ($check_col && $check_col->num_rows == 0) {
    $conn->query("ALTER TABLE planner_tasks ADD COLUMN priority ENUM('High', 'Medium', 'Low') DEFAULT 'Medium'");
}

// Auto-fix: Ensure 'priority' column exists in subjects (prevents query failure)
$check_sub_prio = $conn->query("SHOW COLUMNS FROM subjects LIKE 'priority'");
if ($check_sub_prio && $check_sub_prio->num_rows == 0) {
    $conn->query("ALTER TABLE subjects ADD COLUMN priority ENUM('High', 'Medium', 'Low') DEFAULT 'Medium'");
}

// Handle Task Status Toggle from Dashboard
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['toggle_task_id'])) {
    $t_id = intval($_POST['toggle_task_id']);
    $c_status = $_POST['current_status'];
    $n_status = ($c_status == 'pending') ? 'completed' : 'pending';
    $tab = $_POST['subject_tab'] ?? 'overview';
    
    $stmt = $conn->prepare("UPDATE planner_tasks SET status = ? WHERE id = ? AND user_id = ?");
    $stmt->bind_param("sii", $n_status, $t_id, $user_id);
    $stmt->execute();
    $stmt->close();
    
    header("Location: dashboard.php?subject_tab=" . $tab);
    exit();
}

// Handle Adding Task from Subject Tab
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_subject_task'])) {
    $task_desc = $_POST['task_description'];
    $task_date = $_POST['task_date'];
    $task_prio = $_POST['priority'];
    $task_subj = $_POST['subject_id'];
    
    $stmt = $conn->prepare("INSERT INTO planner_tasks (user_id, task_description, task_date, priority, subject_id, status) VALUES (?, ?, ?, ?, ?, 'pending')");
    $stmt->bind_param("isssi", $user_id, $task_desc, $task_date, $task_prio, $task_subj);
    $stmt->execute();
    $stmt->close();
    
    // Redirect to avoid resubmission
    header("Location: dashboard.php?subject_tab=" . $task_subj);
    exit();
}

// Fetch User Info
$user_res = $conn->query("SELECT username FROM users WHERE id = $user_id");
$username = $user_res->fetch_assoc()['username'];

// Dynamic Greeting
$hour = date('H');
if ($hour < 12) $greeting = "Good Morning";
elseif ($hour < 18) $greeting = "Good Afternoon";
else $greeting = "Good Evening";

// Fetch At-a-Glance Stats
// Modified to show Total Pending Tasks instead of just today's
$total_pending_q = $conn->query("SELECT COUNT(*) as count FROM (
    SELECT id FROM planner_tasks WHERE user_id = $user_id AND status = 'pending' 
    UNION ALL 
    SELECT id FROM assignments WHERE user_id = $user_id AND status = 'pending' 
    UNION ALL 
    SELECT id FROM tests WHERE user_id = $user_id AND status = 'pending'
) as tasks");
$total_pending = ($total_pending_q) ? $total_pending_q->fetch_assoc()['count'] : 0;

$next_week = date('Y-m-d', strtotime('+7 days'));
$upcoming_tests_q = $conn->query("SELECT COUNT(*) as count FROM tests WHERE user_id = $user_id AND test_date BETWEEN '$today' AND '$next_week'");
$upcoming_tests = ($upcoming_tests_q) ? $upcoming_tests_q->fetch_assoc()['count'] : 0;

// Fetch Total Completed Tasks (For Badges)
$completed_tasks_q = $conn->query("SELECT COUNT(*) as count FROM planner_tasks WHERE user_id = $user_id AND status = 'completed'");
$completed_tasks_total = ($completed_tasks_q) ? $completed_tasks_q->fetch_assoc()['count'] : 0;

$total_study_q = $conn->query("SELECT SUM(duration_seconds) as total FROM study_sessions WHERE user_id = $user_id AND created_at >= '$start_of_week'");
$total_study_seconds = ($total_study_q) ? ($total_study_q->fetch_assoc()['total'] ?? 0) : 0;
$total_study_hours = round($total_study_seconds / 3600, 1);

// INNOVATIVE FEATURE: Calculate Study Streak
$streak = 0;
$streak_q = $conn->query("SELECT DISTINCT DATE(created_at) as study_date FROM study_sessions WHERE user_id = $user_id ORDER BY study_date DESC");
if ($streak_q && $streak_q->num_rows > 0) {
    $dates = [];
    while ($row = $streak_q->fetch_assoc()) {
        $dates[] = $row['study_date'];
    }

    $streak_check_date = new DateTime();
    $yesterday = (new DateTime())->modify('-1 day');

    if (in_array($streak_check_date->format('Y-m-d'), $dates)) {
        $streak = 1;
        $current_date = $streak_check_date;
    } else if (in_array($yesterday->format('Y-m-d'), $dates)) {
        $streak = 1;
        $current_date = $yesterday;
    }

    if ($streak > 0) {
        for ($i = 1; $i < count($dates); $i++) {
            $previous_day_in_loop = (clone $current_date)->modify('-1 day')->format('Y-m-d');
            if (isset($dates[$i]) && $dates[$i] == $previous_day_in_loop) {
                $streak++;
                $current_date->modify('-1 day');
            } else {
                break; // Gap found
            }
        }
    }
}

// Fetch Subject Progress
$subjects_q = $conn->query("SELECT id, subject_name, weekly_goal_hours, priority FROM subjects WHERE user_id = $user_id");
$subjects_progress = [];
if ($subjects_q) {
    while ($subject = $subjects_q->fetch_assoc()) {
        $subject_id = $subject['id'];
        $study_time_q = $conn->query("SELECT SUM(duration_seconds) as total FROM study_sessions WHERE user_id = $user_id AND subject_id = $subject_id AND created_at >= '$start_of_week'");
        $studied_seconds = ($study_time_q) ? ($study_time_q->fetch_assoc()['total'] ?? 0) : 0;
        $studied_hours = round($studied_seconds / 3600, 1);
        $goal_hours = $subject['weekly_goal_hours'];
        $progress_percent = ($goal_hours > 0) ? min(100, round(($studied_hours / $goal_hours) * 100)) : 0;

        // Check for upcoming tests in the next 7 days for this subject
        $test_check = $conn->query("SELECT test_date FROM tests WHERE user_id = $user_id AND subject_id = $subject_id AND test_date BETWEEN '$today' AND '$next_week' ORDER BY test_date ASC LIMIT 1");
        $next_test_date = ($test_check && $test_check->num_rows > 0) ? $test_check->fetch_assoc()['test_date'] : null;

        // Calculate Dynamic Score for Sorting
        // Base: High=3, Medium=2, Low=1
        $score = ($subject['priority'] == 'High') ? 3 : (($subject['priority'] == 'Medium') ? 2 : 1);
        
        // Boost score if test is coming up
        if ($next_test_date) {
            $score += 10; // Massive boost to float to top
        }

        $subjects_progress[] = [
            'name' => $subject['subject_name'],
            'studied' => $studied_hours,
            'goal' => $goal_hours,
            'percent' => $progress_percent,
            'priority' => $subject['priority'],
            'next_test' => $next_test_date,
            'sort_score' => $score
        ];
    }
    
    // Sort by calculated score (Descending)
    usort($subjects_progress, function($a, $b) {
        return $b['sort_score'] <=> $a['sort_score'];
    });
}

// Fetch Upcoming Deadlines
// Modified to include Planner Tasks and Priority
$upcoming_items_q = $conn->query("
    SELECT title, date, type, priority FROM (
        SELECT task_description as title, task_date as date, 'Task' as type, priority FROM planner_tasks WHERE user_id = $user_id AND task_date >= '$today' AND status = 'pending'
        UNION ALL 
        SELECT title, due_date as date, 'Assignment' as type, 'Medium' as priority FROM assignments WHERE user_id = $user_id AND due_date >= '$today' AND status = 'pending'
        UNION ALL 
        SELECT title, test_date as date, 'Test' as type, 'High' as priority FROM tests WHERE user_id = $user_id AND test_date >= '$today' AND status = 'pending'
    ) AS all_items
    ORDER BY date ASC LIMIT 10
");

// Fetch Calendar Events for Dashboard (Current Year)
$cal_events = [];
$cal_start = date('Y-01-01');
$cal_end = date('Y-12-31');

// Tasks
$q_cal_tasks = $conn->query("SELECT id, task_description as title, task_date as date, status, priority FROM planner_tasks WHERE user_id = $user_id AND task_date BETWEEN '$cal_start' AND '$cal_end'");
if($q_cal_tasks) {
    while($row = $q_cal_tasks->fetch_assoc()) {
        $color = ($row['status'] == 'completed') ? '#dfe1e6' : '#36b37e'; // Green for tasks
        $cal_events[] = [
            'title' => $row['title'],
            'start' => $row['date'],
            'color' => $color,
            'url' => "view_task.php?id=" . $row['id'] . "&type=Task"
        ];
    }
}

// Assignments
$q_cal_assign = $conn->query("SELECT id, title, due_date as date, status FROM assignments WHERE user_id = $user_id AND due_date BETWEEN '$cal_start' AND '$cal_end'");
if($q_cal_assign) {
    while($row = $q_cal_assign->fetch_assoc()) {
        $color = ($row['status'] == 'completed') ? '#dfe1e6' : '#ffab00'; // Orange for assignments
        $cal_events[] = [
            'title' => $row['title'],
            'start' => $row['date'],
            'color' => $color,
            'url' => "view_task.php?id=" . $row['id'] . "&type=Assignment"
        ];
    }
}

// Tests
$q_cal_tests = $conn->query("SELECT id, title, test_date as date, status FROM tests WHERE user_id = $user_id AND test_date BETWEEN '$cal_start' AND '$cal_end'");
if($q_cal_tests) {
    while($row = $q_cal_tests->fetch_assoc()) {
        $color = ($row['status'] == 'completed') ? '#dfe1e6' : '#ff5630'; // Red for tests
        $cal_events[] = [
            'title' => $row['title'],
            'start' => $row['date'],
            'color' => $color,
            'url' => "view_task.php?id=" . $row['id'] . "&type=Test"
        ];
    }
}
$json_cal_events = json_encode($cal_events);

// Prepare Chart Data
$chart_labels = [];
$chart_data = [];
foreach ($subjects_progress as $sub) {
    $chart_labels[] = $sub['name'];
    $chart_data[] = $sub['studied'];
}

// Determine Active Tab
$active_tab = isset($_GET['subject_tab']) ? $_GET['subject_tab'] : 'overview';
$active_subject_name = "";
if ($active_tab != 'overview') {
    $sub_name_q = $conn->query("SELECT subject_name FROM subjects WHERE id = " . intval($active_tab));
    if ($sub_name_q && $sub_name_q->num_rows > 0) $active_subject_name = $sub_name_q->fetch_assoc()['subject_name'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard</title>
    <link rel="stylesheet" href="styles.css">
    <script src="script.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js'></script>
    <style>
        /* Tab Styles */
        .tabs { display: flex; gap: 10px; margin-bottom: 20px; overflow-x: auto; padding-bottom: 5px; }
        .tab-btn {
            padding: 10px 20px;
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            color: var(--text-color);
            white-space: nowrap;
            transition: all 0.2s;
        }
        .tab-btn:hover { background: var(--bg-color); }
        .tab-btn.active {
            background: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
        }
        .task-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .task-table th, .task-table td { padding: 10px; text-align: left; border-bottom: 1px solid var(--border-color); }
        .task-table th { background-color: var(--bg-color); font-size: 0.9em; }
    </style>
</head>
<body>
    <header>
        <h1>Student Planner</h1>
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

    <main>
        <div class="welcome-banner">
            <h2><?= $greeting ?>, <?= htmlspecialchars($username) ?>! 👋</h2>
            <p>Ready to crush your goals today? Here is your overview.</p>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">🗓️</div>
                <div>
                    <p class="stat-value"><?= $total_pending ?></p>
                    <p class="stat-label">Total Pending Tasks</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">🔥</div>
                <div>
                    <p class="stat-value"><?= $streak ?></p>
                    <p class="stat-label">Day Study Streak</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">⏱️</div>
                <div>
                    <p class="stat-value"><?= $total_study_hours ?></p>
                    <p class="stat-label">Hours Studied This Week</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">✍️</div>
                <div>
                    <p class="stat-value"><?= $upcoming_tests ?></p>
                    <p class="stat-label">Tests This Week</p>
                </div>
            </div>
        </div>

        <!-- Subject Tabs Navigation -->
        <div class="tabs">
            <a href="dashboard.php?subject_tab=overview" class="tab-btn <?= $active_tab == 'overview' ? 'active' : '' ?>">📊 Overview</a>
            <?php 
            // Reset pointer for subjects query or re-fetch
            if ($subjects_q && $subjects_q->num_rows > 0) {
                $subjects_q->data_seek(0); 
                while($sub = $subjects_q->fetch_assoc()): 
            ?>
                <a href="dashboard.php?subject_tab=<?= $sub['id'] ?>" class="tab-btn <?= $active_tab == $sub['id'] ? 'active' : '' ?>">
                    <?= htmlspecialchars($sub['subject_name']) ?>
                </a>
            <?php 
                endwhile; 
            }
            ?>
        </div>

        <?php if ($active_tab != 'overview'): ?>
            <!-- SUBJECT SPECIFIC VIEW -->
            <div class="dashboard-section">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <h2><?= htmlspecialchars($active_subject_name) ?> Planner</h2>
                    <span class="badge-medium">Subject View</span>
                </div>
                
                <!-- Add Task Form for this Subject -->
                <div style="background: var(--bg-color); padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                    <h4 style="margin-top:0;">Add Task for <?= htmlspecialchars($active_subject_name) ?></h4>
                    <form method="POST" action="dashboard.php" style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <input type="hidden" name="add_subject_task" value="1">
                        <input type="hidden" name="subject_id" value="<?= $active_tab ?>">
                        <input type="text" name="task_description" required placeholder="Task description..." style="flex: 2; margin:0;">
                        <input type="date" name="task_date" required value="<?= date('Y-m-d') ?>" style="flex: 1; margin:0;">
                        <select name="priority" style="flex: 1; margin:0;">
                            <option value="High">High Priority</option>
                            <option value="Medium" selected>Medium Priority</option>
                            <option value="Low">Low Priority</option>
                        </select>
                        <button type="submit" style="flex: 0 0 auto; margin:0;">Add Task</button>
                    </form>
                </div>

                <?php
                // Fetch Tasks for this Subject
                $sub_id = intval($active_tab);
                
                // Daily (Today)
                $daily_tasks = [];
                $q_d = $conn->query("SELECT * FROM planner_tasks WHERE user_id = $user_id AND subject_id = $sub_id AND task_date = '$today' ORDER BY priority DESC");
                while($r = $q_d->fetch_assoc()) $daily_tasks[] = $r;

                // Weekly (This Week)
                $weekly_tasks = [];
                $week_end = date('Y-m-d', strtotime('sunday this week'));
                $q_w = $conn->query("SELECT * FROM planner_tasks WHERE user_id = $user_id AND subject_id = $sub_id AND task_date BETWEEN '$start_of_week' AND '$week_end' ORDER BY task_date ASC");
                while($r = $q_w->fetch_assoc()) $weekly_tasks[] = $r;

                // Monthly (This Month)
                $monthly_tasks = [];
                $month_start = date('Y-m-01');
                $month_end = date('Y-m-t');
                $q_m = $conn->query("SELECT * FROM planner_tasks WHERE user_id = $user_id AND subject_id = $sub_id AND task_date BETWEEN '$month_start' AND '$month_end' ORDER BY task_date ASC");
                while($r = $q_m->fetch_assoc()) $monthly_tasks[] = $r;
                ?>

                <div class="dashboard-grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                    <!-- Daily Table -->
                    <div class="card">
                        <h3>📅 Daily (Today)</h3>
                        <?php if(empty($daily_tasks)): ?><p style="color:gray;">No tasks for today.</p><?php else: ?>
                        <table class="task-table">
                            <thead><tr><th>Task</th><th>Priority</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach($daily_tasks as $t): ?>
                                <tr>
                                    <td>
                                        <a href="view_task.php?id=<?= $t['id'] ?>&type=Task" style="color: var(--text-color); text-decoration: none; font-weight: 500; <?= $t['status'] == 'completed' ? 'text-decoration: line-through; opacity: 0.7;' : '' ?>"><?= htmlspecialchars($t['task_description']) ?></a>
                                    </td>
                                    <td><span class="badge-<?= strtolower($t['priority']) ?>"><?= $t['priority'] ?></span></td>
                                    <td>
                                        <div style="display:flex; gap:5px; align-items:center;">
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="toggle_task_id" value="<?= $t['id'] ?>">
                                                <input type="hidden" name="current_status" value="<?= $t['status'] ?>">
                                                <input type="hidden" name="subject_tab" value="<?= $active_tab ?>">
                                                <button type="submit" title="<?= $t['status'] == 'pending' ? 'Mark as Done' : 'Mark as Pending' ?>" style="padding: 4px 8px; font-size: 0.8em; background: <?= $t['status'] == 'pending' ? 'var(--success)' : 'var(--secondary-text)' ?>; border:none; color:white; border-radius:4px; cursor:pointer;">
                                                    <?= $t['status'] == 'pending' ? '✓' : '↩' ?>
                                                </button>
                                            </form>
                                            <a href="edit_task.php?id=<?= $t['id'] ?>" title="Edit Task" style="font-size: 1.2em; text-decoration: none;">✏️</a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>

                    <!-- Weekly Table -->
                    <div class="card">
                        <h3>🗓️ Weekly (This Week)</h3>
                        <?php if(empty($weekly_tasks)): ?><p style="color:gray;">No tasks this week.</p><?php else: ?>
                        <table class="task-table">
                            <thead><tr><th>Date</th><th>Task</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach($weekly_tasks as $t): ?>
                                <tr>
                                    <td><?= date('D M j', strtotime($t['task_date'])) ?></td>
                                    <td>
                                        <a href="view_task.php?id=<?= $t['id'] ?>&type=Task" style="color: var(--text-color); text-decoration: none; font-weight: 500; <?= $t['status'] == 'completed' ? 'text-decoration: line-through; opacity: 0.7;' : '' ?>"><?= htmlspecialchars($t['task_description']) ?></a>
                                    </td>
                                    <td>
                                        <div style="display:flex; gap:5px; align-items:center;">
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="toggle_task_id" value="<?= $t['id'] ?>">
                                                <input type="hidden" name="current_status" value="<?= $t['status'] ?>">
                                                <input type="hidden" name="subject_tab" value="<?= $active_tab ?>">
                                                <button type="submit" title="<?= $t['status'] == 'pending' ? 'Mark as Done' : 'Mark as Pending' ?>" style="padding: 4px 8px; font-size: 0.8em; background: <?= $t['status'] == 'pending' ? 'var(--success)' : 'var(--secondary-text)' ?>; border:none; color:white; border-radius:4px; cursor:pointer;">
                                                    <?= $t['status'] == 'pending' ? '✓' : '↩' ?>
                                                </button>
                                            </form>
                                            <a href="edit_task.php?id=<?= $t['id'] ?>" title="Edit Task" style="font-size: 1.2em; text-decoration: none;">✏️</a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Monthly Table (Full Width) -->
                <div class="card" style="margin-top: 20px;">
                    <h3>📆 Monthly (<?= date('F') ?>)</h3>
                    <?php if(empty($monthly_tasks)): ?><p style="color:gray;">No tasks this month.</p><?php else: ?>
                    <table class="task-table">
                        <thead><tr><th>Date</th><th>Task</th><th>Priority</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach($monthly_tasks as $t): ?>
                            <tr>
                                <td><?= date('l, M j', strtotime($t['task_date'])) ?></td>
                                <td>
                                    <a href="view_task.php?id=<?= $t['id'] ?>&type=Task" style="color: var(--text-color); text-decoration: none; font-weight: 500; <?= $t['status'] == 'completed' ? 'text-decoration: line-through; opacity: 0.7;' : '' ?>"><?= htmlspecialchars($t['task_description']) ?></a>
                                </td>
                                <td><span class="badge-<?= strtolower($t['priority']) ?>"><?= $t['priority'] ?></span></td>
                                <td>
                                    <div style="display:flex; gap:5px; align-items:center;">
                                        <form method="POST" style="margin:0;">
                                            <input type="hidden" name="toggle_task_id" value="<?= $t['id'] ?>">
                                            <input type="hidden" name="current_status" value="<?= $t['status'] ?>">
                                            <input type="hidden" name="subject_tab" value="<?= $active_tab ?>">
                                            <button type="submit" title="<?= $t['status'] == 'pending' ? 'Mark as Done' : 'Mark as Pending' ?>" style="padding: 4px 8px; font-size: 0.8em; background: <?= $t['status'] == 'pending' ? 'var(--success)' : 'var(--secondary-text)' ?>; border:none; color:white; border-radius:4px; cursor:pointer;">
                                                <?= $t['status'] == 'pending' ? '✓' : '↩' ?>
                                            </button>
                                        </form>
                                        <a href="edit_task.php?id=<?= $t['id'] ?>" title="Edit Task" style="font-size: 1.2em; text-decoration: none;">✏️</a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>

        <?php else: ?>
            <!-- ORIGINAL DASHBOARD OVERVIEW -->
        <div class="dashboard-layout">
            <div class="main-column">
                <div class="dashboard-section">
                    <h3>Calendar Overview</h3>
                    <div id='calendar'></div>
                </div>

                <div class="dashboard-section">
                    <h3>Your Subjects (Study Fleet)</h3>
                    <div class="booking-grid">
                        <?php if (empty($subjects_progress)): ?>
                            <p>No subjects added yet. <a href="add_subject.php">Add a subject</a> to set a weekly goal.</p>
                        <?php else: ?>
                            <?php foreach ($subjects_progress as $sub): ?>
                                <div class="booking-card">
                                    <div class="booking-card-header">
                                        <strong style="font-size: 1.1em;"><?= htmlspecialchars($sub['name']) ?></strong>
                                        <span class="badge-<?= strtolower($sub['priority']) ?>" style="font-size: 0.8em; padding: 2px 8px; border-radius: 12px;"><?= $sub['priority'] ?></span>
                                    </div>
                                    <div class="booking-card-body">
                                        <?php if($sub['next_test']): ?>
                                            <div style="margin-bottom: 10px; color: var(--danger); font-size: 0.9em; font-weight: 600;">
                                                🔥 Test: <?= date('M j', strtotime($sub['next_test'])) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 0.9em; color: var(--secondary-text);">
                                            <span>Progress</span>
                                            <span><?= $sub['percent'] ?>%</span>
                                        </div>
                                        <div class="progress-container" style="height: 8px; margin: 0 0 10px 0;">
                                            <div class="progress-bar" style="width: <?= $sub['percent'] ?>%;"></div>
                                        </div>
                                        <p style="margin: 0; font-size: 0.9em; color: var(--secondary-text);">
                                            <strong><?= $sub['studied'] ?></strong> / <?= $sub['goal'] ?> hrs this week
                                        </p>
                                    </div>
                                    <div class="booking-card-footer">
                                        <a href="study_timer.php?subject=<?= urlencode($sub['name']) ?>"><button class="booking-btn">Start Session</button></a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Analytics Chart -->
                <div class="dashboard-section">
                    <h3>Study Distribution (This Week)</h3>
                    <div style="max-width: 400px; margin: 0 auto;">
                        <canvas id="studyChart"></canvas>
                    </div>
                </div>

                <!-- Gamification Badges -->
                <div class="dashboard-section">
                    <h3>Your Achievements</h3>
                    <div class="badge-grid">
                        <div class="badge <?= $streak >= 3 ? 'earned' : '' ?>">
                            <span class="badge-icon">🔥</span> Streak Master (3+ Days)
                        </div>
                        <div class="badge <?= $total_study_hours >= 10 ? 'earned' : '' ?>">
                            <span class="badge-icon">📚</span> Bookworm (10+ Hrs/Wk)
                        </div>
                        <div class="badge <?= $completed_tasks_total >= 5 ? 'earned' : '' ?>">
                            <span class="badge-icon">✅</span> Task Slayer (5+ Tasks)
                        </div>
                    </div>
                </div>
            </div>
            <div class="sidebar-column">
                <div class="dashboard-section">
                    <h3>Upcoming Tasks & Deadlines</h3>
                    <div class="upcoming-list">
                        <?php if ($upcoming_items_q && $upcoming_items_q->num_rows > 0): ?>
                            <?php while($item = $upcoming_items_q->fetch_assoc()): ?>
                                <div class="upcoming-item">
                                    <div>
                                        <strong><?= htmlspecialchars($item['title']) ?></strong><br>
                                        <span style="opacity: 0.7; font-size: 0.9em;">
                                            <?= date("D, M j", strtotime($item['date'])) ?>
                                            <span class="badge-<?= strtolower($item['priority']) ?>" style="padding: 1px 4px; border-radius: 3px; font-size: 0.8em; margin-left: 5px;"><?= $item['priority'] ?></span>
                                        </span>
                                    </div>
                                    <span class="item-type <?= $item['type'] ?>"><?= $item['type'] ?></span>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <p>No upcoming deadlines. You're all caught up!</p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="dashboard-section">
                    <h3>Quick Actions</h3>
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        <a href="daily_planner.php"><button style="width: 100%;">View Daily Plan</button></a>
                        <a href="study_timer.php"><button style="width: 100%;">Start Study Session</button></a>
                        <a href="add_subject.php"><button style="width: 100%; background: var(--primary-color);">Manage Subjects</button></a>
                        <a href="add_assignment.php"><button style="width: 100%; background: var(--warning); color: #000;">+ Add Assignment</button></a>
                        <a href="add_test.php"><button style="width: 100%; background: var(--danger);">+ Add Test</button></a>
                        <a href="ai_planner.php"><button style="width: 100%; background: #6a11cb;">Ask AI Planner</button></a>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; // End Active Tab Check ?>
    </main>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var calendarEl = document.getElementById('calendar');
            if (calendarEl) {
                var calendar = new FullCalendar.Calendar(calendarEl, {
                    initialView: 'dayGridMonth',
                    headerToolbar: {
                        left: 'prev,next today',
                        center: 'title',
                        right: 'dayGridMonth,listWeek'
                    },
                    height: 500,
                    events: <?= $json_cal_events ?>
                });
                calendar.render();
            }
        });

        const ctx = document.getElementById('studyChart');
        const chartData = <?= json_encode($chart_data) ?>;
        const chartLabels = <?= json_encode($chart_labels) ?>;
        const hasData = Array.isArray(chartData) && chartData.some(val => val > 0);

        if (ctx && hasData) {
            new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: chartLabels,
                    datasets: [{
                        label: 'Hours Studied',
                        data: chartData,
                        backgroundColor: [
                            '#4a00e0', '#8e2de2', '#36b37e', '#ffab00', '#ff5630', '#0052cc'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        }
                    }
                }
            });
        } else if (ctx) {
            // Handle empty state
            ctx.style.display = 'none';
            const noDataMsg = document.createElement('p');
            noDataMsg.textContent = "No study activity recorded this week yet.";
            noDataMsg.style.textAlign = "center";
            noDataMsg.style.color = "var(--secondary-text)";
            ctx.parentElement.appendChild(noDataMsg);
        }
    </script>
</body>
</html>