<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title = $_POST['title'];
    $test_date = $_POST['test_date'];
    $subject_id = !empty($_POST['subject_id']) ? $_POST['subject_id'] : NULL;
    $user_id = $_SESSION['user_id'];

    $stmt = $conn->prepare("INSERT INTO tests (user_id, title, test_date, subject_id) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("issi", $user_id, $title, $test_date, $subject_id);
    if ($stmt->execute()) {
        $message = "Test added successfully!";
    }
}

// Fetch subjects for dropdown
$subjects = $conn->query("SELECT id, subject_name FROM subjects WHERE user_id = " . $_SESSION['user_id']);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Add Test</title>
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
            <h2>Add New Test</h2>
            <?php if ($message): ?>
                <div class="success-message"><?php echo $message; ?></div>
            <?php endif; ?>
            <form method="POST" action="" style="background: none; padding: 0; box-shadow: none; margin: 0; max-width: 100%;">
                <input type="text" name="title" required placeholder="Test Title">
                <input type="date" name="test_date" required>
                <select name="subject_id" style="width: 100%; padding: 10px; margin-bottom: 15px;">
                    <option value="">-- Select Related Subject (Optional) --</option>
                    <?php if ($subjects): ?>
                        <?php while($sub = $subjects->fetch_assoc()): ?>
                            <option value="<?= $sub['id'] ?>"><?= htmlspecialchars($sub['subject_name']) ?></option>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>
                <button type="submit">Add Test</button>
            </form>
        </div>
    </main>
</body>
</html>