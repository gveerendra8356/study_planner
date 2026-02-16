<?php
session_start();
include 'db.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'User';
$generated_plan = [];
$notification_message = "";

// --- Handle Saving the Plan ---
if (isset($_POST['save_plan']) && isset($_SESSION['ai_plan'])) {
    $plan_to_save = $_SESSION['ai_plan'];
    $stmt = $conn->prepare("INSERT INTO planner_tasks (user_id, task_description, task_date, status) VALUES (?, ?, ?, 'pending')");
    
    foreach ($plan_to_save as $date => $day_data) {
        foreach ($day_data['tasks'] as $task) {
            $stmt->bind_param("iss", $user_id, $task['title'], $date);
            $stmt->execute();
        }
    }
    $stmt->close();
    $notification_message = "Success! The plan has been saved to your Daily Planner.";
    unset($_SESSION['ai_plan']); // Clear session after saving
}

// --- Fetch Subjects for Modal ---
$subjects_for_modal = [];
$subjects_q = $conn->query("SELECT id, subject_name FROM subjects WHERE user_id = $user_id");
if ($subjects_q) {
    while($row = $subjects_q->fetch_assoc()) {
        $subjects_for_modal[] = $row;
    }
}

// --- AI Plan Generation Logic ---
if (isset($_POST['generate_detailed'])) {
    $plan_type = $_POST['plan_type'];
    $input_tests = $_POST['tests'] ?? [];
    $input_assignments = $_POST['assignments'] ?? [];
    $input_topics = trim($_POST['topics'] ?? '');

    // 1. Get all subjects and initialize priority scores
    $subjects = [];
    $priority_scores = [];
    $q = $conn->query("SELECT id, subject_name, priority FROM subjects WHERE user_id = $user_id");
    if ($q) {
        while($row = $q->fetch_assoc()) {
            $subjects[$row['id']] = $row['subject_name'];
            $base_score = ($row['priority'] == 'High') ? 3 : (($row['priority'] == 'Medium') ? 2 : 1);
            $priority_scores[$row['id']] = $base_score;
        }
    }

    // 2. Dynamically increase priority based on test dates
    $today = new DateTime();
    foreach ($input_tests as $test) {
        if (!empty($test['subject_id']) && !empty($test['date'])) {
            $test_date = new DateTime($test['date']);
            $days_until = $today->diff($test_date)->days;
            if ($test_date >= $today) {
                // The closer the test, the higher the score boost.
                $priority_scores[$test['subject_id']] += 50 / ($days_until + 1);
            }
        }
    }

    // 3. Determine date range for the plan
    $dates_map = []; // Key: Y-m-d, Value: Day Name
    if ($plan_type == 'Daily') {
        $d = date('Y-m-d');
        $dates_map[$d] = date('l', strtotime($d));
    } elseif ($plan_type == 'Monthly') {
        $start = strtotime(date('Y-m-01'));
        $end = strtotime(date('Y-m-t'));
        for ($ts = $start; $ts <= $end; $ts += 86400) {
            $d = date('Y-m-d', $ts);
            $dates_map[$d] = date('l', $ts);
        }
    } else { // Weekly
        // Generate for next 7 days starting today
        for ($i = 0; $i < 7; $i++) {
            $d = date('Y-m-d', strtotime("+$i days"));
            $dates_map[$d] = date('l', strtotime($d));
        }
    }

    // 4. Generate the plan
    $generated_plan = [];
    foreach ($dates_map as $date => $day_name) {
        $generated_plan[$date] = [
            'day_name' => $day_name,
            'tasks' => []
        ];
    }
    
    $available_dates = array_keys($dates_map);
    $total_score = array_sum($priority_scores);

    if ($total_score > 0) {
        // Distribute study blocks based on priority scores
        $study_blocks_to_assign = count($available_dates) * 2; // Approx 2 blocks per day
        for ($i = 0; $i < $study_blocks_to_assign; $i++) {
            $rand = rand(1, $total_score);
            $cumulative_score = 0;
            foreach ($priority_scores as $sub_id => $score) {
                $cumulative_score += $score;
                if ($rand <= $cumulative_score) {
                    $date_to_assign = $available_dates[array_rand($available_dates)];
                    $generated_plan[$date_to_assign]['tasks'][] = ['type' => 'Study', 'title' => 'Study: ' . $subjects[$sub_id]];
                    break;
                }
            }
        }
    }

    // 5. Add assignments and topics to the plan
    foreach ($input_assignments as $assignment) {
        if (!empty($assignment['title']) && !empty($assignment['due_date'])) {
            $due_date = $assignment['due_date'];
            if (isset($generated_plan[$due_date])) {
                 $generated_plan[$due_date]['tasks'][] = ['type' => 'Assignment', 'title' => 'Work on: ' . $assignment['title']];
            }
        }
    }
    if (!empty($input_topics)) {
        $date_to_assign = $available_dates[array_rand($available_dates)];
        $generated_plan[$date_to_assign]['tasks'][] = ['type' => 'Topic', 'title' => 'Review Topics'];
    }
    
    // Save to session so we can persist it to DB later
    $_SESSION['ai_plan'] = $generated_plan;

    // 6. SMS Notification Logic
    $user_q = $conn->query("SELECT phone_number FROM users WHERE id = $user_id");
    if ($user_q) {
        $user_phone = $user_q->fetch_assoc()['phone_number'] ?? null;
    } else {
        $user_phone = null;
    }

    if ($user_phone) {
        $notification_message = "Hi $username, your new $plan_type study plan is ready! Check the AI Assistant page.";
        /*
        // --- TWILIO SMS INTEGRATION EXAMPLE ---
        // 1. Install the Twilio PHP library: composer require twilio/sdk
        // 2. Uncomment the code below and fill in your credentials.

        require_once 'vendor/autoload.php'; // Or your path to autoload
        use Twilio\Rest\Client;

        $sid    = "YOUR_TWILIO_ACCOUNT_SID";
        $token  = "YOUR_TWILIO_AUTH_TOKEN";
        $twilio = new Client($sid, $token);

        try {
            $message = $twilio->messages
              ->create($user_phone, // to
                       [
                           "from" => "YOUR_TWILIO_PHONE_NUMBER",
                           "body" => $notification_message
                       ]
              );
            $notification_message = "Plan generated and a notification has been sent to your phone!";
        } catch (Exception $e) {
            $notification_message = "Plan generated, but failed to send SMS. Error: " . $e->getMessage();
        }
        */
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>AI Planner Assistant</title>
    <link rel="stylesheet" href="styles.css">
    <script src="script.js" defer></script>
</head>
<body>
    <header>
        <h1>AI Assistant</h1>
        <nav>
            <ul>
                <li><a href="dashboard.php">Dashboard</a></li>
                <li><a href="ai_planner.php">AI Assistant</a></li>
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
        <div class="welcome-banner" style="margin-bottom: 2rem;">
            <h2>Smart Schedule Generator</h2>
            <p>Let our AI create a personalized plan based on your upcoming tests and assignments.</p>
        </div>

        <div class="dashboard-section" style="text-align: center; display: flex; justify-content: center; gap: 1rem;">
            <button class="generate-btn" data-plan-type="Daily" style="font-size: 1.1rem; padding: 1rem 2rem;">✨ Generate Daily Plan</button>
            <button class="generate-btn" data-plan-type="Weekly" style="font-size: 1.1rem; padding: 1rem 2rem;">✨ Generate Weekly Plan</button>
            <button class="generate-btn" data-plan-type="Monthly" style="font-size: 1.1rem; padding: 1rem 2rem;">✨ Generate Monthly Plan</button>
        </div>

        <?php if (!empty($notification_message)): ?>
            <div class="success-message"><?= htmlspecialchars($notification_message) ?></div>
        <?php endif; ?>
        
        <?php if (!empty($generated_plan)): ?>
            <div class="dashboard-section" style="text-align: center; margin-bottom: 20px;">
                <form method="POST">
                    <button type="submit" name="save_plan" style="background: var(--success); font-size: 1.1rem;">💾 Save This Plan to My Schedule</button>
                </form>
            </div>
            <div class="dashboard-grid">
                <?php foreach ($generated_plan as $date => $day_data): ?>
                    <div class="card">
                        <h3><?= $day_data['day_name'] ?> <small style="font-size:0.6em; opacity:0.7;"><?= $date ?></small></h3>
                        <?php if (empty($day_data['tasks'])): ?>
                            <p style="color: var(--secondary-text); font-style: italic;">A light day. Good for review or relaxation.</p>
                        <?php else: ?>
                            <?php foreach ($day_data['tasks'] as $session): ?>
                                <div class="task-item" style="border-left-color: <?= $session['type'] == 'Study' ? 'var(--primary-color)' : 'var(--warning)' ?>;">
                                    <strong><?= htmlspecialchars($session['title']) ?></strong>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php elseif (isset($_POST['generate_detailed']) && empty($subjects_for_modal)): ?>
             <div class="dashboard-section" style="text-align: center;">
                <p>No subjects found. Please <a href="add_subject.php">add subjects</a> first.</p>
             </div>
        <?php endif; ?>
    </main>

    <!-- Modal for AI Requirements -->
    <div id="ai-modal" class="modal-overlay" style="display: none;">
        <div class="modal-content">
            <span class="modal-close">&times;</span>
            <h3>Generate <span id="plan-type-title"></span> Plan</h3>
            <p>Provide details to help the AI create a better plan for you.</p>
            <form method="POST">
                <input type="hidden" name="plan_type" id="plan_type_input">
                
                <h4>Upcoming Tests</h4>
                <div id="tests-container"></div>
                <button type="button" id="add-test-btn">+ Add Test</button>
                
                <hr>
                
                <h4>Upcoming Assignments</h4>
                <div id="assignments-container"></div>
                <button type="button" id="add-assignment-btn">+ Add Assignment</button>
                
                <hr>
                
                <h4>Topics to Cover</h4>
                <textarea name="topics" placeholder="List any specific topics or chapters you need to focus on, one per line..." style="width: 100%; min-height: 80px;"></textarea>
                
                <button type="submit" name="generate_detailed" style="width: 100%; padding: 1rem; margin-top: 1.5rem; font-size: 1.1rem;">Generate My Plan</button>
            </form>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const modal = document.getElementById('ai-modal');
        const closeModalBtn = document.querySelector('.modal-close');
        const generateBtns = document.querySelectorAll('.generate-btn');
        const planTypeTitle = document.getElementById('plan-type-title');
        const planTypeInput = document.getElementById('plan_type_input');

        generateBtns.forEach(btn => {
            btn.addEventListener('click', function() {
                const planType = this.dataset.planType;
                planTypeTitle.textContent = planType;
                planTypeInput.value = planType;
                modal.style.display = 'flex';
            });
        });

        closeModalBtn.addEventListener('click', () => modal.style.display = 'none');
        window.addEventListener('click', (e) => {
            if (e.target === modal) modal.style.display = 'none';
        });

        // Dynamic input for tests
        const testsContainer = document.getElementById('tests-container');
        document.getElementById('add-test-btn').addEventListener('click', function() {
            const index = testsContainer.children.length;
            const subjectsOptions = <?= json_encode($subjects_for_modal) ?>;
            let optionsHTML = subjectsOptions.map(s => `<option value="${s.id}">${s.subject_name}</option>`).join('');

            const row = document.createElement('div');
            row.className = 'dynamic-input-row';
            row.innerHTML = `<select name="tests[${index}][subject_id]">${optionsHTML}</select><input type="date" name="tests[${index}][date]"><button type="button" onclick="this.parentElement.remove()">X</button>`;
            testsContainer.appendChild(row);
        });

        // Dynamic input for assignments
        const assignmentsContainer = document.getElementById('assignments-container');
        document.getElementById('add-assignment-btn').addEventListener('click', function() {
            const index = assignmentsContainer.children.length;
            const row = document.createElement('div');
            row.className = 'dynamic-input-row';
            row.innerHTML = `<input type="text" name="assignments[${index}][title]" placeholder="Assignment Title"><input type="date" name="assignments[${index}][due_date]"><button type="button" onclick="this.parentElement.remove()">X</button>`;
            assignmentsContainer.appendChild(row);
        });
    });
    </script>
</body>
</html>