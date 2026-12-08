
<?php
require_once __DIR__ . "/db.php";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>QuickBite | TAMCC Campus Delivery</title>

    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>

<body>

<header class="navbar">
    <a href="index.php" class="logo">
        Quick<span>Bite.</span>
    </a>

    <nav>
        <a href="index.php">Home</a>
        <a href="#how-it-works">How It Works</a>
        <a href="#about">About</a>
    </nav>

    <div class="nav-buttons">
        <a href="login.php" class="login-btn">Log In</a>
        <a href="register.php" class="signup-btn">Get Started</a>
    </div>
</header>

<main>

<section class="hero">

    <div class="hero-content">

        <div class="announcement">
            <span class="status-dot"></span>
            MADE FOR TAMCC STUDENTS
        </div>

        <h1>
            Your cravings.<br>
            <span>Our delivery.</span>
        </h1>

        <p>
            Busy with classes? Don't worry about leaving your spot.
            Let a QuickBite worker collect your food and bring it
            straight to you.
        </p>

        <div class="hero-buttons">
            <a href="register.php" class="primary-btn">
                Order Now <span>→</span>
            </a>

            <a href="#how-it-works" class="secondary-btn">
                Learn More
            </a>
        </div>

        <div class="hero-note">
            <span>✓</span> Simple ordering
            <span>✓</span> Campus delivery
        </div>

    </div>

    <div class="hero-visual">

        <div class="orange-circle"></div>

        <div class="food-card">
            <div class="food-emoji">🍔</div>
            <div class="food-caption">
                <strong>Your food, your way.</strong>
                <span>Delivered across campus.</span>
            </div>
        </div>

        <div class="floating-card">
            <span class="delivery-icon">🛵</span>
            <div>
                <strong>Quick delivery</strong>
                <small>Right to your location</small>
            </div>
        </div>

    </div>

</section>

<section class="how-section" id="how-it-works">

    <div class="section-heading">
        <span class="eyebrow">HOW IT WORKS</span>
        <h2>Getting food is that simple.</h2>
        <p>Three easy steps. One less thing to worry about.</p>
    </div>

    <div class="steps">

        <div class="step-card">
            <div class="step-number">01</div>
            <div class="step-icon">📍</div>
            <h3>Tell us where</h3>
            <p>
                Enter where your food should be collected
                and where you want it delivered.
            </p>
        </div>

        <div class="step-card">
            <div class="step-number">02</div>
            <div class="step-icon">🛵</div>
            <h3>Choose your worker</h3>
            <p>
                Select an available QuickBite worker
                to handle your delivery.
            </p>
        </div>

        <div class="step-card">
            <div class="step-number">03</div>
            <div class="step-icon">🍟</div>
            <h3>Enjoy your food</h3>
            <p>
                Your worker collects your order
                and brings it straight to you.
            </p>
        </div>

    </div>

</section>

<section class="about-section" id="about">
    <div>
        <span class="eyebrow">MADE FOR CAMPUS LIFE</span>
        <h2>More time for what matters.</h2>
        <p>
            QuickBite is a student-powered delivery service
            designed to make campus life more convenient
            for the TAMCC community.
        </p>
    </div>

    <a href="register.php" class="primary-btn">
        Join QuickBite →
    </a>
</section>

</main>

<footer>
    <a href="index.php" class="logo">
        Quick<span>Bite.</span>
    </a>

    <p>Made for the TAMCC community.</p>
    <small>© 2026 QuickBite. All rights reserved.</small>
</footer>

</body>
</html>
