<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Study Planner</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Study Planner</h1>
        <nav>
            <ul>
                <li><a href="login.php">Login</a></li>
                <li><a href="register.php">Register</a></li>
            </ul>
        </nav>
    </header>

    <main>
        <section class="hero hero-background">
            <h1 style="color: white; text-shadow: 0 2px 4px rgba(0,0,0,0.5);">Plan Your Academic Success</h1>
            <p style="color: white; text-shadow: 0 1px 2px rgba(0,0,0,0.5);">The smartest way to book your study sessions and track your progress.</p>
            
            <!-- Booking-style Widget -->
            <div style="background: white; padding: 20px; border-radius: 8px; max-width: 800px; margin: 30px auto; display: flex; gap: 10px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); flex-wrap: wrap;">
                <div style="flex: 1; min-width: 200px; text-align: left;">
                    <label style="display: block; font-size: 0.8em; color: #666; margin-bottom: 5px;">What to study?</label>
                    <input type="text" placeholder="e.g. Mathematics" style="margin: 0; border: 1px solid #ddd;">
                </div>
                <div style="flex: 1; min-width: 200px; text-align: left;">
                    <label style="display: block; font-size: 0.8em; color: #666; margin-bottom: 5px;">Goal Duration</label>
                    <select style="margin: 0; border: 1px solid #ddd;">
                        <option>1 Hour</option>
                        <option>2 Hours</option>
                        <option>4 Hours</option>
                    </select>
                </div>
                <div style="flex: 0 0 auto; display: flex; align-items: end;">
                    <a href="register.php" style="text-decoration: none;"><button style="height: 46px; margin-bottom: 1px; background: var(--warning); color: black;">Get Started</button></a>
                </div>
            </div>
        </section>

        <div class="dashboard-grid">
            <div class="feature-card">
                <img src="https://images.unsplash.com/photo-1506784983877-45594efa4cbe?auto=format&fit=crop&w=500&q=60" alt="Planning">
                <div class="feature-card-content">
                    <h3>📅 Smart Planning</h3>
                    <p>Organize your daily, weekly, and monthly schedules effortlessly.</p>
                </div>
            </div>
            <div class="feature-card">
                <img src="https://images.unsplash.com/photo-1434030216411-0b793f4b4173?auto=format&fit=crop&w=500&q=60" alt="Focus">
                <div class="feature-card-content">
                    <h3>⏱️ Focus Timer</h3>
                    <p>Boost productivity with our built-in study timer for each subject.</p>
                </div>
            </div>
            <div class="feature-card">
                <img src="https://images.unsplash.com/photo-1551288049-bebda4e38f71?auto=format&fit=crop&w=500&q=60" alt="Progress">
                <div class="feature-card-content">
                    <h3>📊 Progress Tracking</h3>
                    <p>Visualize your achievements and stay on top of your assignments.</p>
                </div>
            </div>
        </div>
    </main>

    <footer>
        <p>&copy; <?php echo date("Y"); ?> Study Planner. All rights reserved.</p>
    </footer>
</body>
</html>