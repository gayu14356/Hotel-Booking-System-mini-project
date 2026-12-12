<?php
require __DIR__ . '/config.php';
$page = $_GET['page'] ?? 'home';
$today = date('Y-m-d');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Create a user account.
    if ($action === 'register') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $address = trim($_POST['address'] ?? '');
        $pass = $_POST['password'] ?? '';
        $confirm = $_POST['confirm'] ?? '';

        if (!$name) {
            $error = 'Please enter your full name.';
        } elseif (!preg_match('/^[0-9]{10}$/', $phone)) {
            $error = 'Phone number must contain exactly 10 digits.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (!$address) {
            $error = 'Please enter your address.';
        } elseif (strlen($pass) < 8) {
            $error = 'Password must contain at least 8 characters.';
        } elseif ($pass !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $q = $db->prepare('SELECT id FROM users WHERE email=? OR phone=?');
            $q->bind_param('ss', $email, $phone);
            $q->execute();

            if ($q->get_result()->num_rows) {
                $error = 'Email or phone number is already registered.';
            } else {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $q = $db->prepare('INSERT INTO users(name,phone,email,address,password) VALUES(?,?,?,?,?)');
                $q->bind_param('sssss', $name, $phone, $email, $address, $hash);
                $q->execute();
                flash('Registration successful. Please log in.');
                go('?page=login');
            }
        }
        $page = 'register';
    }

    // Log in using either email or phone number.
    if ($action === 'login') {
        $identity = strtolower(trim($_POST['email'] ?? ''));
        $pass = $_POST['password'] ?? '';

        $q = $db->prepare('SELECT id,name,password FROM users WHERE email=? OR phone=? LIMIT 1');
        $q->bind_param('ss', $identity, $identity);
        $q->execute();
        $user = $q->get_result()->fetch_assoc();

        if (!$user) {
            $error = 'Account not found. Check your email address or phone number.';
        } elseif (!password_verify($pass, $user['password'])) {
            $error = 'Incorrect password. Please try again.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            go('?page=home');
        }
        $page = 'login';
    }

    // Check room capacity and date availability before saving a booking.
    if ($action === 'book') {
        if (!logged()) {
            flash('Please log in before booking.');
            go('?page=login');
        }

        $room = (int)($_POST['room_id'] ?? 0);
        $in = $_POST['checkin'] ?? '';
        $out = $_POST['checkout'] ?? '';
        $adults = max(0, (int)($_POST['adults'] ?? 0));
        $under = max(0, (int)($_POST['under5'] ?? 0));
        $over = max(0, (int)($_POST['over5'] ?? 0));

        if (!$in || !$out || $in < $today || $out <= $in ||
            $adults + $under + $over < 1 || $adults > 20 || $under + $over > 20) {
            $error = 'Choose valid dates and at least one guest. Adult count may be zero; room limits still apply.';
        } else {
            $q = $db->prepare('SELECT * FROM rooms WHERE id=? AND active=1');
            $q->bind_param('i', $room);
            $q->execute();
            $roomData = $q->get_result()->fetch_assoc();

            if (!$roomData || $adults > (int)$roomData['adults'] ||
                $under + $over > (int)$roomData['children']) {
                $error = 'Guest count exceeds this room capacity.';
            } else {
                $q = $db->prepare("SELECT COUNT(*) AS n FROM bookings
                    WHERE room_id=? AND status<>'cancelled' AND checkin<? AND checkout>?");
                $q->bind_param('iss', $room, $out, $in);
                $q->execute();
                $busy = (int)$q->get_result()->fetch_assoc()['n'];

                if ($busy >= $roomData['quantity']) {
                    $error = 'Sorry, this room is not available for those dates.';
                } else {
                    $days = (new DateTime($in))->diff(new DateTime($out))->days;

                    // Children under five are free; children aged five or more pay half rate.
                    $total = ($roomData['price'] + $over * $roomData['price'] * 0.5) * $days;

                    $uid = (int)$_SESSION['user_id'];

                    $q = $db->prepare('INSERT INTO bookings
                        (user_id,room_id,checkin,checkout,adults,children_under5,children_over5,nights,total,status)
                        VALUES(?,?,?,?,?,?,?,?,?,"pending")');

                    $q->bind_param('iissiiiid', $uid, $room, $in, $out, $adults, $under, $over, $days, $total);
                    $q->execute();

                    flash('Booking created. Pay 50% advance to confirm your demo booking.');
                    go('?page=payment&id=' . $q->insert_id);
                }
            }
        }
        $page = 'rooms';
    }

    // Demo payment: collect 50% advance and save the selected payment method.
    if ($action === 'pay' && logged()) {
        $id = (int)($_POST['booking_id'] ?? 0);
        $uid = (int)$_SESSION['user_id'];

        $method = $_POST['payment_method'] ?? '';

        $allowedMethods = ['UPI', 'Credit Card', 'Debit Card', 'Net Banking'];

        if (!in_array($method, $allowedMethods, true)) {
            $error = 'Please select a valid payment method.';
            $page = 'payment';
        } else {
            $q = $db->prepare("UPDATE bookings
                SET advance_paid=total/2,
                    payment_method=?,
                    status='confirmed'
                WHERE id=? AND user_id=? AND status='pending'");

            $q->bind_param('sii', $method, $id, $uid);
            $q->execute();

            if ($q->affected_rows > 0) {
                flash('Demo payment successful. Remaining 50% is payable at the hotel.');
                go('?page=mybookings');
            } else {
                flash('This booking has already been paid or is not available.');
                go('?page=mybookings');
            }
        }
    }
}

if ($page === 'logout') {
    session_destroy();
    go('?page=home');
}

// Load the selected booking only for its owner.
if ($page === 'payment' && logged()) {
    $id = (int)($_GET['id'] ?? 0);
    $uid = (int)$_SESSION['user_id'];

    $q = $db->prepare('SELECT b.*,r.name FROM bookings b JOIN rooms r ON r.id=b.room_id WHERE b.id=? AND b.user_id=?');
    $q->bind_param('ii', $id, $uid);
    $q->execute();
    $payment = $q->get_result()->fetch_assoc();

    if (!$payment) {
        go('?page=mybookings');
    }
}

$rooms = $db->query('SELECT * FROM rooms WHERE active=1 ORDER BY price');
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Christ Hotel</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

<header>
    <a class="brand" href="?">CHRIST <span>HOTEL</span></a>

    <nav>
        <a href="?">Home</a>
        <a href="?page=rooms">Rooms</a>

        <?php if (logged()): ?>
            <a href="?page=mybookings">My bookings</a>
            <a href="?page=logout">Logout (<?= e($_SESSION['user_name']) ?>)</a>
        <?php else: ?>
            <a href="?page=login">Login</a>
            <a class="navbtn" href="?page=register">Register</a>
        <?php endif; ?>
    </nav>
</header>

<?php showflash(); ?>

<?php if ($error): ?>
    <p class="notice error"><?= e($error) ?></p>
<?php endif; ?>


<?php if ($page === 'home'): ?>

    <section class="hero">

        <img id="hero-image" src="assets/slide1.jpg" alt="Christ Hotel">

        <div class="hero-copy">
            <p>WELCOME TO CHRIST HOTEL</p>
            <h1>A calm stay.<br>A better journey.</h1>
            <a class="button" href="?page=rooms">Explore rooms</a>
        </div>

        <button class="slide prev" aria-label="Previous">‹</button>
        <button class="slide next" aria-label="Next">›</button>

        <div class="dots">
            <button class="dot active" aria-label="Slide 1"></button>
            <button class="dot" aria-label="Slide 2"></button>
            <button class="dot" aria-label="Slide 3"></button>
        </div>

    </section>

    <section class="intro">
        <p class="eyebrow">YOUR COMFORT, OUR PRIORITY</p>
        <h2>Stay with comfort</h2>
        <p>Thoughtfully designed rooms, warm hospitality and simple booking in one place.</p>
    </section>

    <section class="cards">

        <?php while ($r = $rooms->fetch_assoc()): ?>

            <article class="card">

                <img src="assets/<?= e($r['image']) ?>" alt="<?= e($r['name']) ?>">

                <div>
                    <h3><?= e($r['name']) ?></h3>
                    <p>₹<?= number_format($r['price']) ?> <small>/ night</small></p>
                    <p><?= e($r['description']) ?></p>
                    <a class="button" href="?page=rooms">Book this room</a>
                </div>

            </article>

        <?php endwhile; ?>

    </section>


<?php elseif ($page === 'register'): ?>

    <main class="panel">

        <h1>Create account</h1>

        <form method="post">

            <input type="hidden" name="action" value="register">

            <label>
                Full name
                <input name="name" required>
            </label>

            <label>
                Phone number
                <input name="phone" type="tel" inputmode="numeric"
                    pattern="[0-9]{10}" minlength="10" maxlength="10"
                    autocomplete="tel"
                    oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,10)"
                    required>
                <small>Enter exactly 10 digits.</small>
            </label>

            <label>
                Email
                <input name="email" type="email" maxlength="150"
                    autocomplete="email" placeholder="name@example.com" required>
            </label>

            <label>
                Address
                <textarea name="address" required></textarea>
            </label>

            <label>
                Password
                <input name="password" type="password" minlength="8"
                    autocomplete="new-password" required>
                <small>At least 8 characters.</small>
            </label>

            <label>
                Confirm password
                <input name="confirm" type="password" minlength="8"
                    autocomplete="new-password" required>
            </label>

            <button class="button">Register</button>

        </form>

        <p>Already registered? <a href="?page=login">Login</a></p>

    </main>


<?php elseif ($page === 'login'): ?>

    <main class="panel">

        <h1>Welcome back</h1>

        <form method="post">

            <input type="hidden" name="action" value="login">

            <label>
                Email or phone
                <input name="email" required>
            </label>

            <label>
                Password
                <input name="password" type="password" required>
            </label>

            <button class="button">Login</button>

        </form>

        <p>New here? <a href="?page=register">Create an account</a></p>

    </main>


<?php elseif ($page === 'rooms'): ?>

    <main class="wide">

        <h1>Our rooms</h1>

        <div class="cards">

            <?php $rooms->data_seek(0); while ($r = $rooms->fetch_assoc()): ?>

                <article class="card">

                    <img src="assets/<?= e($r['image']) ?>" alt="<?= e($r['name']) ?>">

                    <div>

                        <h2><?= e($r['name']) ?></h2>

                        <p>
                            ₹<?= number_format($r['price']) ?> / night
                            · Up to <?= $r['adults'] ?> adults,
                            <?= $r['children'] ?> children
                        </p>

                        <p><?= e($r['description']) ?></p>

                        <form method="post" class="booking">

                            <input type="hidden" name="action" value="book">
                            <input type="hidden" name="room_id" value="<?= $r['id'] ?>">

                            <label>
                                Check-in
                                <input type="date" name="checkin" min="<?= $today ?>" required>
                            </label>

                            <label>
                                Check-out
                                <input type="date" name="checkout" min="<?= $today ?>" required>
                            </label>

                            <label>
                                Adults
                                <select name="adults">
                                    <?php for ($i=0; $i<=$r['adults']; $i++) echo "<option>$i</option>"; ?>
                                </select>
                            </label>

                            <label>
                                Children under 5
                                <select name="under5">
                                    <?php for ($i=0; $i<=$r['children']; $i++) echo "<option>$i</option>"; ?>
                                </select>
                            </label>

                            <label>
                                Children 5 or older
                                <select name="over5">
                                    <?php for ($i=0; $i<=$r['children']; $i++) echo "<option>$i</option>"; ?>
                                </select>
                            </label>

                            <button class="button">Check &amp; book</button>

                        </form>

                        <small>
                            Adult count can be zero. Under 5: free ·
                            Age 5+: half the room rate per child.
                        </small>

                    </div>

                </article>

            <?php endwhile; ?>

        </div>

    </main>


<?php elseif ($page === 'payment' && !empty($payment)): ?>

    <main class="panel">

        <h1>Demo payment</h1>

        <p>
            <?= e($payment['name']) ?> ·
            <?= e($payment['checkin']) ?> to
            <?= e($payment['checkout']) ?>
        </p>

        <h2>
            Total: ₹<?= number_format($payment['total'], 2) ?>
        </h2>

        <p>
            Pay now (50%):
            <strong>₹<?= number_format($payment['total'] / 2, 2) ?></strong>
        </p>

        <p>Balance 50% can be paid at hotel check-in.</p>

        <form method="post">

            <input type="hidden" name="action" value="pay">
            <input type="hidden" name="booking_id" value="<?= $payment['id'] ?>">

            <label>
                Select payment method

                <select name="payment_method" required>
                    <option value="">-- Select Payment Method --</option>
                    <option value="UPI">UPI</option>
                    <option value="Credit Card">Credit Card</option>
                    <option value="Debit Card">Debit Card</option>
                    <option value="Net Banking">Net Banking</option>
                </select>
            </label>

            <button class="button">Pay 50% Advance (Demo)</button>

        </form>

    </main>


<?php elseif ($page === 'mybookings' && logged()): ?>

    <main class="wide">

        <h1>My bookings</h1>

        <div class="tablewrap">

            <table>

                <tr>
                    <th>Room</th>
                    <th>Dates</th>
                    <th>Guests</th>
                    <th>Total</th>
                    <th>Advance</th>
                    <th>Payment Method</th>
                    <th>Status</th>
                </tr>

                <?php

                $uid = (int)$_SESSION['user_id'];

                $q = $db->prepare('SELECT b.*,r.name
                    FROM bookings b
                    JOIN rooms r ON r.id=b.room_id
                    WHERE b.user_id=?
                    ORDER BY b.id DESC');

                $q->bind_param('i', $uid);
                $q->execute();

                $list = $q->get_result();

                while ($b = $list->fetch_assoc()):

                ?>

                    <tr>

                        <td><?= e($b['name']) ?></td>

                        <td>
                            <?= e($b['checkin']) ?> –
                            <?= e($b['checkout']) ?>
                        </td>

                        <td>
                            <?= $b['adults'] ?> adults,
                            <?= $b['children_under5'] + $b['children_over5'] ?> children
                        </td>

                        <td>
                            ₹<?= number_format($b['total'], 2) ?>
                        </td>

                        <td>
                            ₹<?= number_format($b['advance_paid'], 2) ?>
                        </td>

                        <td>
                            <?= !empty($b['payment_method'])
                                ? e($b['payment_method'])
                                : 'Not paid' ?>
                        </td>

                        <td>

                            <?= e($b['status']) ?>

                            <?php if ($b['status'] === 'pending'): ?>
                                <a href="?page=payment&id=<?= $b['id'] ?>">Pay</a>
                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endwhile; ?>

            </table>

        </div>

    </main>


<?php else: ?>

    <main class="panel">
        <h1>Page not found</h1>
        <a href="?">Go home</a>
    </main>

<?php endif; ?>


<footer>
    © <?= date('Y') ?> Christ Hotel · Bengaluru ·
    <a href="admin/">Admin</a>
</footer>

<script src="app.js"></script>

</body>
</html>