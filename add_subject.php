<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$message = "";
$error = "";
$user_id = $_SESSION['user_id'];

// Auto-fix: Ensure 'monthly_goal' column exists in subjects
$check_col = $conn->query("SHOW COLUMNS FROM subjects LIKE 'monthly_goal'");
if ($check_col && $check_col->num_rows == 0) {
    $conn->query("ALTER TABLE subjects ADD COLUMN monthly_goal TEXT NULL");
}

// Handle Deletion
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_subject_id'])) {
    $subject_id_to_delete = intval($_POST['delete_subject_id']);
    
    $stmt = $conn->prepare("DELETE FROM subjects WHERE id = ? AND user_id = ?");
    $stmt->bind_param("ii", $subject_id_to_delete, $user_id);
    if ($stmt->execute()) {
        $message = "Subject deleted successfully.";
    } else {
        $error = "Error deleting subject.";
    }
    $stmt->close();
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['subject_name'])) {
    $subject_name = trim($_POST['subject_name']);
    $weekly_goal = intval($_POST['weekly_goal']);
    $priority = $_POST['priority'];
    $monthly_goal = isset($_POST['monthly_goal']) ? trim($_POST['monthly_goal']) : '';

    // Check for duplicates
    $check = $conn->prepare("SELECT id FROM subjects WHERE user_id = ? AND subject_name = ?");
    if ($check === false) {
        die("Error preparing check statement: " . $conn->error);
    }
    $check->bind_param("is", $user_id, $subject_name);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        $error = "Subject already exists!";
    } else {
        $stmt = $conn->prepare("INSERT INTO subjects (user_id, subject_name, weekly_goal_hours, priority, monthly_goal) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("isiss", $user_id, $subject_name, $weekly_goal, $priority, $monthly_goal);
            if ($stmt->execute()) {
                $new_subject_id = $stmt->insert_id;
                
                // Handle Tests Insertion
                if (isset($_POST['tests']) && is_array($_POST['tests'])) {
                    $test_stmt = $conn->prepare("INSERT INTO tests (user_id, subject_id, title, test_date, status) VALUES (?, ?, ?, ?, 'pending')");
                    foreach ($_POST['tests'] as $test) {
                        $t_title = trim($test['title']);
                        $t_date = $test['date'];
                        if (!empty($t_title) && !empty($t_date)) {
                            $test_stmt->bind_param("iiss", $user_id, $new_subject_id, $t_title, $t_date);
                            $test_stmt->execute();
                        }
                    }
                    $test_stmt->close();
                }
                
                $message = "Subject and details added successfully!";
            }
            $stmt->close();
        } else {
            $error = "Database Error: " . $conn->error;
        }
    }
    $check->close();
}

// Handle Search and Sort
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$sort = isset($_GET['sort']) ? $_GET['sort'] : 'name_asc';

$query = "SELECT id, subject_name, weekly_goal_hours, priority, monthly_goal FROM subjects WHERE user_id = $user_id";
if ($search) {
    $query .= " AND subject_name LIKE '%" . $conn->real_escape_string($search) . "%'";
}

switch ($sort) {
    case 'priority_high': $query .= " ORDER BY FIELD(priority, 'High', 'Medium', 'Low')"; break;
    case 'priority_low': $query .= " ORDER BY FIELD(priority, 'Low', 'Medium', 'High')"; break;
    case 'name_desc': $query .= " ORDER BY subject_name DESC"; break;
    default: $query .= " ORDER BY subject_name ASC"; break;
}

$subjects_q = $conn->query($query);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Add Subject</title>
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
        <div class="form-section">
            <h2>Manage Subjects</h2>
            <?php if ($message): ?>
                <div class="success-message"><?php echo $message; ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="error-message"><?php echo $error; ?></div>
            <?php endif; ?>
            <form method="POST" action="" style="background: none; padding: 0; box-shadow: none; margin: 0; max-width: 100%;">
                <input type="text" name="subject_name" required placeholder="Subject Name (e.g., Mathematics)">
                <input type="number" name="weekly_goal" required placeholder="Weekly Study Goal (Hours)" min="1">
                
                <label>Monthly Goal</label>
                <textarea name="monthly_goal" placeholder="What do you want to achieve this month? (e.g. Finish Chapter 3)" style="width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 4px; margin-bottom: 15px; font-family: inherit;"></textarea>
                
                <label>Priority</label>
                <select name="priority" style="width: 100%; padding: 10px; margin-bottom: 15px;">
                    <option value="High">High</option>
                    <option value="Medium" selected>Medium</option>
                    <option value="Low">Low</option>
                </select>

                <label>Upcoming Tests (Optional)</label>
                <div id="tests-container" style="margin-bottom: 10px;"></div>
                <button type="button" id="add-test-btn" style="background: var(--card-bg); color: var(--text-color); border: 1px solid var(--border-color); margin-bottom: 15px; width: auto; padding: 8px 15px; font-size: 0.9em;">+ Add Test Date</button>
                
                <button type="submit">Add Subject</button>
            </form>
        </div>

        <div class="dashboard-section">
            <h3>Your Subjects</h3>
            
            <!-- Search and Sort Form -->
            <form method="GET" action="" style="display: flex; gap: 10px; margin-bottom: 20px; background: none; padding: 0; box-shadow: none;">
                <input type="text" name="search" placeholder="Search subjects..." value="<?= htmlspecialchars($search) ?>" style="margin: 0;">
                <select name="sort" style="margin: 0; width: auto;" onchange="this.form.submit()">
                    <option value="name_asc" <?= $sort == 'name_asc' ? 'selected' : '' ?>>Name (A-Z)</option>
                    <option value="name_desc" <?= $sort == 'name_desc' ? 'selected' : '' ?>>Name (Z-A)</option>
                    <option value="priority_high" <?= $sort == 'priority_high' ? 'selected' : '' ?>>Priority (High First)</option>
                    <option value="priority_low" <?= $sort == 'priority_low' ? 'selected' : '' ?>>Priority (Low First)</option>
                </select>
                <button type="submit" style="width: auto;">Search</button>
            </form>

            <div class="settings-list">
                <?php if ($subjects_q && $subjects_q->num_rows > 0): ?>
                    <?php while($subject = $subjects_q->fetch_assoc()): ?>
                        <div class="setting-item">
                            <div class="details">
                                <strong><?= htmlspecialchars($subject['subject_name']) ?></strong><br>
                                <span style="opacity: 0.7; font-size: 0.9em;">Goal: <?= $subject['weekly_goal_hours'] ?> hrs/wk • Priority: <?= $subject['priority'] ?></span>
                                <?php if(!empty($subject['monthly_goal'])): ?>
                                    <div style="font-size: 0.85em; color: var(--secondary-text); margin-top: 4px;">📅 Monthly: <?= htmlspecialchars($subject['monthly_goal']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="actions">
                                <a href="edit_subject.php?id=<?= $subject['id'] ?>" class="edit-btn">Edit</a>
                                <form method="POST" onsubmit="return confirm('Are you sure you want to delete this subject?');" style="display:inline;">
                                    <input type="hidden" name="delete_subject_id" value="<?= $subject['id'] ?>">
                                    <button type="submit" class="delete-btn">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p>No subjects added yet.</p>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <script>
    document.getElementById('add-test-btn').addEventListener('click', function() {
        const container = document.getElementById('tests-container');
        const index = container.children.length;
        const div = document.createElement('div');
        div.style.display = 'flex';
        div.style.gap = '10px';
        div.style.marginBottom = '10px';
        div.innerHTML = `
            <input type="text" name="tests[${index}][title]" placeholder="Test Name (e.g. Midterm)" required style="flex: 1; margin:0;">
            <input type="date" name="tests[${index}][date]" required style="flex: 1; margin:0;">
            <button type="button" onclick="this.parentElement.remove()" style="background: var(--danger); width: auto; padding: 0 10px; margin:0;">X</button>
        `;
        container.appendChild(div);
    });
    </script>
</body>
</html>