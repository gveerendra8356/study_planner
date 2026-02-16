<?php
// d:\xampp\htdocs\capstone\install.php
include 'db.php';

// 1. Users Table
$sql = "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100) NOT NULL,
    phone_number VARCHAR(20) NULL
)";
if ($conn->query($sql) === TRUE) {
    echo "Table 'users' check: OK.<br>";
} else {
    echo "Error creating table 'users': " . $conn->error . "<br>";
}

// 2. Subjects Table
$sql = "CREATE TABLE IF NOT EXISTS subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    subject_name VARCHAR(100) NOT NULL,
    weekly_goal_hours INT DEFAULT 0,
    priority ENUM('High', 'Medium', 'Low') DEFAULT 'Medium',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";
if ($conn->query($sql) === TRUE) {
    echo "Table 'subjects' check: OK.<br>";
} else {
    echo "Error creating table 'subjects': " . $conn->error . "<br>";
}

// 3. Planner Tasks Table (This is the one causing your error)
$sql = "CREATE TABLE IF NOT EXISTS planner_tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    task_description VARCHAR(255) NOT NULL,
    task_date DATE NOT NULL,
    priority ENUM('High', 'Medium', 'Low') DEFAULT 'Medium',
    status ENUM('pending', 'completed') DEFAULT 'pending',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";
if ($conn->query($sql) === TRUE) {
    echo "Table 'planner_tasks' check: OK.<br>";
} else {
    echo "Error creating table 'planner_tasks': " . $conn->error . "<br>";
}

// Fix for missing priority column in existing installations
$check_col = $conn->query("SHOW COLUMNS FROM planner_tasks LIKE 'priority'");
if ($check_col && $check_col->num_rows == 0) {
    $alter_sql = "ALTER TABLE planner_tasks ADD COLUMN priority ENUM('High', 'Medium', 'Low') DEFAULT 'Medium'";
    if ($conn->query($alter_sql) === TRUE) {
        echo "Updated table 'planner_tasks': Added 'priority' column.<br>";
    } else {
        echo "Error updating table 'planner_tasks': " . $conn->error . "<br>";
    }
}

// Fix for missing subject_id column in existing installations
$check_sub_col = $conn->query("SHOW COLUMNS FROM planner_tasks LIKE 'subject_id'");
if ($check_sub_col && $check_sub_col->num_rows == 0) {
    $alter_sql = "ALTER TABLE planner_tasks ADD COLUMN subject_id INT NULL, ADD CONSTRAINT fk_planner_subject FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL";
    if ($conn->query($alter_sql) === TRUE) {
        echo "Updated table 'planner_tasks': Added 'subject_id' column.<br>";
    } else {
        echo "Error updating table 'planner_tasks': " . $conn->error . "<br>";
    }
}

// 4. Assignments Table
$sql = "CREATE TABLE IF NOT EXISTS assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('pending', 'completed') DEFAULT 'pending',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";
if ($conn->query($sql) === TRUE) {
    echo "Table 'assignments' check: OK.<br>";
} else {
    echo "Error creating table 'assignments': " . $conn->error . "<br>";
}

// 5. Tests Table
$sql = "CREATE TABLE IF NOT EXISTS tests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    test_date DATE NOT NULL,
    subject_id INT NULL,
    status ENUM('pending', 'completed') DEFAULT 'pending',
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";
if ($conn->query($sql) === TRUE) {
    echo "Table 'tests' check: OK.<br>";
} else {
    echo "Error creating table 'tests': " . $conn->error . "<br>";
}

// 6. Study Sessions Table
$sql = "CREATE TABLE IF NOT EXISTS study_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    subject_id INT NOT NULL,
    duration_seconds INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
)";
if ($conn->query($sql) === TRUE) {
    echo "Table 'study_sessions' check: OK.<br>";
} else {
    echo "Error creating table 'study_sessions': " . $conn->error . "<br>";
}

// Fix for missing phone_number column in existing installations
$check_user_col = $conn->query("SHOW COLUMNS FROM users LIKE 'phone_number'");
if ($check_user_col && $check_user_col->num_rows == 0) {
    $alter_sql = "ALTER TABLE users ADD COLUMN phone_number VARCHAR(20) NULL";
    if ($conn->query($alter_sql) === TRUE) {
        echo "Updated table 'users': Added 'phone_number' column.<br>";
    } else {
        echo "Error updating table 'users': " . $conn->error . "<br>";
    }
}

$conn->close();
echo "<br><strong>Database setup complete! You can now use the application.</strong>";
?>
