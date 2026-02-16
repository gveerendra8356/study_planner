<?php
session_start();
include 'db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Auto-fix: Ensure 'phone_number' column exists in users
$check_col = $conn->query("SHOW COLUMNS FROM users LIKE 'phone_number'");
if ($check_col && $check_col->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN phone_number VARCHAR(20) NULL");
}

$user_id = $_SESSION['user_id'];
$message = "";
$error = "";

// Handle Profile Information Update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone_number']);

    if (empty($username) || empty($email)) {
        $error = "Username and Email are required.";
    } else {
        // Prepare statement to prevent SQL injection
        $stmt = $conn->prepare("UPDATE users SET username = ?, email = ?, phone_number = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("sssi", $username, $email, $phone, $user_id);
            if ($stmt->execute()) {
                $message = "Profile updated successfully.";
                $_SESSION['username'] = $username; // Update session variable
            } else {
                $error = "Error updating profile: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $error = "Database error: " . $conn->error;
        }
    }
}

// Handle Password Update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_password'])) {
    $current_pass = $_POST['current_password'];
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];

    if (empty($current_pass) || empty($new_pass) || empty($confirm_pass)) {
        $error = "All password fields are required.";
    } elseif ($new_pass !== $confirm_pass) {
        $error = "New passwords do not match.";
    } else {
        // Verify current password
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result && $row = $result->fetch_assoc()) {
                if (password_verify($current_pass, $row['password'])) {
                    // Update to new password
                    $hashed_password = password_hash($new_pass, PASSWORD_DEFAULT);
                    $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                    if ($update_stmt) {
                        $update_stmt->bind_param("si", $hashed_password, $user_id);
                        if ($update_stmt->execute()) {
                            $message = "Password changed successfully.";
                        } else {
                            $error = "Error updating password.";
                        }
                        $update_stmt->close();
                    }
                } else {
                    $error = "Incorrect current password.";
                }
            } else {
                $error = "User not found.";
            }
            $stmt->close();
        } else {
            $error = "Database error: " . $conn->error;
        }
    }
}

// Fetch Current User Data
// We use prepared statements and check for errors to avoid "fetch_assoc() on bool"
$user = ['username' => '', 'email' => '', 'phone_number' => '']; // Default values

$stmt = $conn->prepare("SELECT username, email, phone_number FROM users WHERE id = ?");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();
    } else {
        $error = "Could not fetch user details.";
    }
    $stmt->close();
} else {
    $error = "Database connection error: " . $conn->error;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Profile</title>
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
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
                <h2>My Profile</h2>
                <a href="settings.php" style="font-size: 0.9em;">&larr; Back to Settings</a>
            </div>

            <?php if ($message): ?><div class="success-message"><?= htmlspecialchars($message) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="error-message"><?= htmlspecialchars($error) ?></div><?php endif; ?>

            <!-- Profile Info Form -->
            <form method="POST" action="">
                <input type="hidden" name="update_profile" value="1">
                
                <label>Username</label>
                <input type="text" name="username" value="<?= htmlspecialchars($user['username']) ?>" required>
                
                <label>Email</label>
                <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required>
                
                <label>Phone Number (for SMS notifications)</label>
                <input type="text" name="phone_number" value="<?= htmlspecialchars($user['phone_number'] ?? '') ?>" placeholder="+1234567890">
                
                <button type="submit">Update Profile</button>
            </form>

            <hr style="margin: 30px 0; border: 0; border-top: 1px solid var(--border-color);">

            <!-- Change Password Form -->
            <h3>Change Password</h3>
            <form method="POST" action="">
                <input type="hidden" name="update_password" value="1">
                
                <label>Current Password</label>
                <input type="password" name="current_password" required>
                
                <label>New Password</label>
                <input type="password" name="new_password" required>
                
                <label>Confirm New Password</label>
                <input type="password" name="confirm_password" required>
                
                <button type="submit" style="background: var(--secondary-text);">Change Password</button>
            </form>
        </div>
    </main>
</body>
</html>