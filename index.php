<?php
session_start();
$db = new SQLite3('smm_panel.db');

$db->exec("CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    google_id TEXT UNIQUE,
    email TEXT UNIQUE,
    name TEXT,
    password TEXT,
    wallet REAL DEFAULT 0,
    banned INTEGER DEFAULT 0,
    photo TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    platform TEXT,
    category TEXT,
    service TEXT,
    link TEXT,
    quantity INTEGER,
    price REAL,
    total REAL,
    status TEXT DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS fund_requests (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    amount REAL,
    utr TEXT,
    status TEXT DEFAULT 'pending',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    message TEXT,
    seen INTEGER DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

$db->exec("CREATE TABLE IF NOT EXISTS admin_logins (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    login_time DATETIME DEFAULT CURRENT_TIMESTAMP
)");

define('ADMIN_KEY', 'VENON-X-OWNER');

// Google Login
if(isset($_POST['google_credential'])) {
    $cred = json_decode(base64_decode($_POST['google_credential']), true);
    $google_id = $cred['sub'];
    $email = $cred['email'];
    $name = $cred['name'];
    $photo = $cred['picture'];
    
    $check = $db->querySingle("SELECT id, banned FROM users WHERE google_id='$google_id'", true);
    if($check) {
        if($check['banned'] == 1) { $_SESSION['banned'] = true; }
        else { $_SESSION['user_id'] = $check['id']; }
    } else {
        $db->exec("INSERT INTO users (google_id, email, name, photo, wallet) VALUES ('$google_id', '$email', '$name', '$photo', 0)");
        $user_id = $db->lastInsertRowID();
        $_SESSION['user_id'] = $user_id;
        $db->exec("INSERT INTO admin_logins (user_id) VALUES ($user_id)");
    }
    header("Location: index.php");
    exit;
}

// Email Signup
if(isset($_POST['signup'])) {
    $email = $_POST['email'];
    $name = $_POST['name'];
    $pass = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $check = $db->querySingle("SELECT id FROM users WHERE email='$email'", true);
    if(!$check) {
        $db->exec("INSERT INTO users (email, name, password, wallet) VALUES ('$email', '$name', '$pass', 0)");
        $user_id = $db->lastInsertRowID();
        $_SESSION['user_id'] = $user_id;
        $db->exec("INSERT INTO admin_logins (user_id) VALUES ($user_id)");
    }
    header("Location: index.php");
    exit;
}

// Email Login
if(isset($_POST['login'])) {
    $email = $_POST['email'];
    $pass = $_POST['password'];
    $user = $db->querySingle("SELECT * FROM users WHERE email='$email'", true);
    if($user && password_verify($pass, $user['password'])) {
        if($user['banned'] == 1) { $_SESSION['banned'] = true; }
        else { $_SESSION['user_id'] = $user['id']; }
        $db->exec("INSERT INTO admin_logins (user_id) VALUES ({$user['id']})");
    }
    header("Location: index.php");
    exit;
}

// Admin Login
if(isset($_POST['admin_login'])) {
    if($_POST['admin_key'] == ADMIN_KEY) {
        $_SESSION['admin_logged'] = true;
        header("Location: index.php?admin=1");
        exit;
    } else {
        $admin_error = "Invalid Admin Key!";
    }
}

// Admin Logout
if(isset($_GET['admin_logout'])) {
    unset($_SESSION['admin_logged']);
    header("Location: index.php");
    exit;
}

// Add to Cart (Removed - No Cart)
// Checkout (Removed - No Cart)

// Add Funds Request
if(isset($_POST['add_funds_req'])) {
    $amount = floatval($_POST['amount']);
    $utr = $_POST['utr'];
    $uid = $_SESSION['user_id'];
    if($amount >= 10) {
        $db->exec("INSERT INTO fund_requests (user_id, amount, utr) VALUES ($uid, $amount, '$utr')");
        $_SESSION['success_msg'] = "✅ Request sent. Admin will approve within 24 hours!";
    } else { 
        $_SESSION['error_msg'] = "⚠️ Minimum deposit is ₹10";
    }
    header("Location: index.php");
    exit;
}

// Place Order
if(isset($_POST['place_order'])) {
    $platform = $_POST['platform'];
    $category = $_POST['category'];
    $service = $_POST['service'];
    $link = $_POST['link'];
    $quantity = intval($_POST['quantity']);
    $price_per_1000 = floatval($_POST['price']);
    $total = ($price_per_1000 / 1000) * $quantity;
    $uid = $_SESSION['user_id'];
    $user = $db->querySingle("SELECT * FROM users WHERE id=$uid", true);
    if($user['wallet'] >= $total) {
        $db->exec("UPDATE users SET wallet = wallet - $total WHERE id=$uid");
        $db->exec("INSERT INTO orders (user_id, platform, category, service, link, quantity, price, total) VALUES ($uid, '$platform', '$category', '$service', '$link', $quantity, $price_per_1000, $total)");
        $_SESSION['success_msg'] = "✅ Order placed successfully!";
    } else {
        $_SESSION['error_msg'] = "⚠️ Insufficient balance. Please add funds.";
    }
    header("Location: index.php");
    exit;
}

// Logout
if(isset($_GET['logout'])) { session_destroy(); header("Location: index.php"); exit; }

// ========== ADMIN ACTIONS ==========
if(isset($_SESSION['admin_logged'])) {
    if(isset($_GET['approve_fund'])) {
        $id = intval($_GET['approve_fund']);
        $fund = $db->querySingle("SELECT * FROM fund_requests WHERE id=$id", true);
        if($fund && $fund['status'] == 'pending') {
            $db->exec("UPDATE users SET wallet = wallet + {$fund['amount']} WHERE id = {$fund['user_id']}");
            $db->exec("UPDATE fund_requests SET status='approved' WHERE id=$id");
            $db->exec("INSERT INTO notifications (user_id, message) VALUES ({$fund['user_id']}, 'Your fund request of ₹{$fund['amount']} has been approved!')");
        }
        header("Location: index.php?admin=1&tab=funds");
        exit;
    }
    
    if(isset($_GET['reject_fund'])) {
        $id = intval($_GET['reject_fund']);
        $db->exec("UPDATE fund_requests SET status='rejected' WHERE id=$id");
        header("Location: index.php?admin=1&tab=funds");
        exit;
    }
    
    if(isset($_POST['add_cash'])) {
        $user_id = intval($_POST['user_id']);
        $amount = floatval($_POST['amount']);
        $db->exec("UPDATE users SET wallet = wallet + $amount WHERE id = $user_id");
        $db->exec("INSERT INTO notifications (user_id, message) VALUES ($user_id, 'Admin added ₹$amount to your wallet!')");
        header("Location: index.php?admin=1&tab=users");
        exit;
    }
    
    if(isset($_GET['complete_order'])) {
        $id = intval($_GET['complete_order']);
        $order = $db->querySingle("SELECT * FROM orders WHERE id=$id", true);
        if($order) {
            $db->exec("UPDATE orders SET status='completed' WHERE id=$id");
            $db->exec("INSERT INTO notifications (user_id, message) VALUES ({$order['user_id']}, 'Your order for {$order['service']} has been completed!')");
        }
        header("Location: index.php?admin=1&tab=orders");
        exit;
    }
    
    if(isset($_POST['broadcast'])) {
        $msg = $_POST['broadcast_msg'];
        $users = $db->query("SELECT id FROM users");
        while($u = $users->fetchArray()) {
            $db->exec("INSERT INTO notifications (user_id, message) VALUES ({$u['id']}, '$msg')");
        }
        header("Location: index.php?admin=1&tab=broadcast");
        exit;
    }
}

$user = null;
$banned = false;
if(isset($_SESSION['user_id'])) {
    $user = $db->querySingle("SELECT * FROM users WHERE id=".$_SESSION['user_id'], true);
    if($user && $user['banned'] == 1) $banned = true;
}

$success_msg = isset($_SESSION['success_msg']) ? $_SESSION['success_msg'] : '';
$error_msg = isset($_SESSION['error_msg']) ? $_SESSION['error_msg'] : '';
unset($_SESSION['success_msg'], $_SESSION['error_msg']);

// Services Data
$telegram_cats = [
    'Telegram Members Non Drop' => [
        ['name' => 'Telegram Non Drop Members [15K/Day] [Instant] [Refill - 30 Days]', 'price' => 38.00],
        ['name' => 'Telegram Real Members [Super Instant] - 30 Days Refill', 'price' => 87.75],
    ],
    'Telegram Members Country Targeted' => [
        ['name' => 'Telegram Members India | Non Drop 3 days', 'price' => 34.56],
        ['name' => 'Telegram Members Russia HQ | Non Drop 3 days', 'price' => 43.41],
    ],
];

$instagram_cats = [
    'Instagram Followers (Guaranteed)' => [
        ['name' => 'Instagram Followers [Speed - 100K/Day] [Refill - 365Days]', 'price' => 82.23],
        ['name' => 'Instagram Followers [Refill - 30Days] [Speed: 10K-30K/Day]', 'price' => 49.73],
    ],
    'Instagram Reel Views' => [
        ['name' => 'INSTAGRAM REEL VIEWS [Cheapest] - 20K Views', 'price' => 7.00],
        ['name' => 'INSTAGRAM REEL VIEWS [Natural Speed] - 20K Views', 'price' => 9.00],
    ],
];

$all_categories = array_merge($telegram_cats, $instagram_cats);
$venom_logo = "https://i.ibb.co/R4ccFrw4/file-76.jpg";
$login_bg = "https://i.ibb.co/tpZzfXH3/file-109.jpg";
$place_order_img = "https://i.ibb.co/1fC0M75B/file-110.jpg";
$telegram_icon = "https://i.ibb.co/6jQK0fK/file-99.jpg";
$instagram_icon = "https://i.ibb.co/SXBKM3cS/file-100.jpg";

$is_admin = isset($_SESSION['admin_logged']) && isset($_GET['admin']);
$admin_tab = isset($_GET['tab']) ? $_GET['tab'] : 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>VENOM X | SMM Panel</title>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #0a0a0a; color: #fff; }
        
        /* Login Page */
        .login-page { min-height: 100vh; display: flex; justify-content: center; align-items: center; background: url('<?php echo $login_bg; ?>') no-repeat center center/cover; padding: 20px; }
        .login-card { background: rgba(0,0,0,0.85); backdrop-filter: blur(10px); border-radius: 20px; padding: 40px; width: 100%; max-width: 420px; text-align: center; border: 1px solid #9b59b6; }
        .logo-img { max-width: 180px; margin-bottom: 20px; }
        input { width: 100%; padding: 12px; margin: 10px 0; background: #1a1a1a; border: 1px solid #333; border-radius: 8px; color: #fff; }
        button { width: 100%; padding: 12px; background: #9b59b6; color: #fff; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; }
        .switch { margin-top: 15px; color: #aaa; cursor: pointer; }
        .switch span { color: #9b59b6; }
        .admin-link { margin-top: 20px; font-size: 12px; color: #666; text-decoration: none; display: inline-block; }
        
        /* Dashboard */
        .dashboard { min-height: 100vh; background: #0a0a0a; padding: 20px; }
        .navbar { display: flex; justify-content: space-between; align-items: center; background: #111; padding: 15px; border-radius: 12px; margin-bottom: 20px; border: 1px solid #9b59b6; }
        .navbar-logo { height: 40px; }
        .menu-icon { font-size: 24px; cursor: pointer; }
        .wallet-card { background: #1a0033; padding: 20px; border-radius: 12px; margin-bottom: 20px; text-align: center; border: 1px solid #9b59b6; }
        .wallet-amount { font-size: 2rem; color: #9b59b6; font-weight: bold; }
        .top-menu { display: flex; justify-content: center; gap: 15px; margin-bottom: 20px; flex-wrap: wrap; }
        .top-menu button { width: auto; padding: 8px 18px; background: #1a0033; border: 1px solid #9b59b6; font-size: 13px; cursor: pointer; }
        
        /* Sidebar */
        .sidebar { position: fixed; top: 0; left: -280px; width: 280px; height: 100%; background: #111; border-right: 1px solid #9b59b6; transition: 0.3s; padding: 20px; z-index: 1000; }
        .sidebar.open { left: 0; }
        .close-sidebar { text-align: right; font-size: 24px; cursor: pointer; color: #9b59b6; }
        .menu-item { padding: 12px; margin: 8px 0; cursor: pointer; border-radius: 8px; text-align: center; background: #1a0033; }
        .menu-item:hover { background: #9b59b6; }
        
        /* Popups */
        .page-popup { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.95); z-index: 2000; display: none; overflow-y: auto; padding: 20px; }
        .popup-card { background: #111; border-radius: 20px; padding: 30px; max-width: 500px; margin: 50px auto; border: 1px solid #9b59b6; }
        .order-item, .notif-item { background: #1a1a1a; padding: 10px; margin: 8px 0; border-radius: 8px; border-left: 3px solid #9b59b6; text-align: left; }
        
        /* Platform Buttons */
        .platform-btns { display: flex; justify-content: center; gap: 40px; margin: 20px 0; flex-wrap: wrap; }
        .platform-btn { background: #1a0033; border: 1px solid #9b59b6; padding: 15px 40px; cursor: pointer; border-radius: 50px; display: flex; align-items: center; gap: 12px; transition: 0.3s; }
        .platform-btn:hover { background: #9b59b6; transform: scale(1.05); }
        .platform-icon { width: 35px; }
        .platform-btn span { font-size: 18px; font-weight: bold; }
        
        /* Service Select */
        .service-select { width: 100%; padding: 12px; margin: 10px 0; background: #1a1a1a; border: 1px solid #333; border-radius: 8px; color: #fff; font-size: 14px; }
        .total-display { font-size: 1.3rem; font-weight: bold; margin: 15px 0; color: #9b59b6; text-align: center; }
        
        /* Place Order Image */
        .place-order-img { width: 100%; max-width: 300px; display: block; margin: 20px auto; border-radius: 12px; }
        
        /* Telegram Support Button - Bottom Right */
        .telegram-fixed { position: fixed; bottom: 20px; right: 20px; background: #0088cc; color: #fff; padding: 12px 20px; border-radius: 50px; text-decoration: none; z-index: 100; font-weight: bold; display: flex; align-items: center; gap: 8px; box-shadow: 0 4px 10px rgba(0,0,0,0.3); }
        
        /* Success/Error Messages */
        .success-msg { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); background: #00cc66; color: #fff; padding: 12px 25px; border-radius: 50px; z-index: 2000; font-weight: bold; animation: fadeOut 2s ease-in-out forwards; }
        .error-msg { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); background: #ff4444; color: #fff; padding: 12px 25px; border-radius: 50px; z-index: 2000; font-weight: bold; animation: fadeOut 2s ease-in-out forwards; }
        @keyframes fadeOut { 0% { opacity: 1; } 70% { opacity: 1; } 100% { opacity: 0; visibility: hidden; } }
        
        /* Popup */
        .popup { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.95); display: none; justify-content: center; align-items: center; z-index: 3000; }
        .small-popup-card { background: #111; border-radius: 20px; padding: 30px; width: 90%; max-width: 400px; border: 1px solid #9b59b6; text-align: center; }
        .bonus-btns { display: flex; flex-wrap: wrap; gap: 10px; margin: 15px 0; }
        .bonus-btn { flex: 1; background: #1a0033; border: 1px solid #9b59b6; padding: 10px; cursor: pointer; }
        
        /* Admin Panel */
        .admin-container { min-height: 100vh; background: #0a0a0a; padding: 20px; }
        .admin-header { background: #1a0033; padding: 15px; border-radius: 12px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; border: 1px solid #9b59b6; }
        .admin-tabs { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
        .admin-tab { background: #1a0033; border: 1px solid #9b59b6; padding: 8px 15px; border-radius: 8px; cursor: pointer; color: #fff; text-decoration: none; }
        .admin-tab.active { background: #9b59b6; }
        .admin-table { width: 100%; border-collapse: collapse; background: #111; border-radius: 12px; }
        .admin-table th, .admin-table td { padding: 12px; border: 1px solid #333; text-align: left; }
        .admin-table th { background: #1a0033; color: #9b59b6; }
        .approve-btn { background: #00cc66; padding: 5px 10px; border-radius: 5px; text-decoration: none; color: #fff; display: inline-block; }
        .reject-btn { background: #ff4444; padding: 5px 10px; border-radius: 5px; text-decoration: none; color: #fff; display: inline-block; }
        .complete-btn { background: #ffaa00; padding: 5px 10px; border-radius: 5px; text-decoration: none; color: #000; }
        
        @media (max-width: 768px) { .platform-btns { gap: 20px; } .platform-btn { padding: 12px 25px; } }
    </style>
</head>
<body>

<?php if($success_msg): ?>
    <div class="success-msg"><?php echo $success_msg; ?></div>
<?php endif; ?>
<?php if($error_msg): ?>
    <div class="error-msg"><?php echo $error_msg; ?></div>
<?php endif; ?>

<?php if($is_admin): ?>
<!-- ADMIN PANEL -->
<div class="admin-container">
    <div class="admin-header">
        <div style="font-size:1.5rem;font-weight:bold;background:linear-gradient(90deg,#9b59b6,#ff00cc);-webkit-background-clip:text;background-clip:text;color:transparent;">ADMIN PANEL</div>
        <a href="index.php?admin_logout=1" style="background:#ff4444;padding:8px 15px;border-radius:8px;text-decoration:none;color:#fff;">Exit Admin</a>
    </div>
    <div class="admin-tabs">
        <a href="?admin=1&tab=dashboard" class="admin-tab <?php echo $admin_tab=='dashboard'?'active':''; ?>">Dashboard</a>
        <a href="?admin=1&tab=funds" class="admin-tab <?php echo $admin_tab=='funds'?'active':''; ?>">Payments</a>
        <a href="?admin=1&tab=orders" class="admin-tab <?php echo $admin_tab=='orders'?'active':''; ?>">Orders</a>
        <a href="?admin=1&tab=users" class="admin-tab <?php echo $admin_tab=='users'?'active':''; ?>">Users</a>
        <a href="?admin=1&tab=broadcast" class="admin-tab <?php echo $admin_tab=='broadcast'?'active':''; ?>">Broadcast</a>
    </div>
    
    <?php if($admin_tab=='dashboard'): ?>
    <div class="wallet-card">
        <h3>Admin Dashboard</h3>
        <?php $total_users=$db->querySingle("SELECT COUNT(*) FROM users"); $total_orders=$db->querySingle("SELECT COUNT(*) FROM orders"); $pending_funds=$db->querySingle("SELECT COUNT(*) FROM fund_requests WHERE status='pending'"); ?>
        <p><strong>Total Users:</strong> <?php echo $total_users; ?></p>
        <p><strong>Total Orders:</strong> <?php echo $total_orders; ?></p>
        <p><strong>Pending Fund Requests:</strong> <?php echo $pending_funds; ?></p>
    </div>
    <div class="wallet-card">
        <h3>Recent Logins</h3>
        <table class="admin-table"><tr><th>User ID</th><th>Email</th><th>Login Time</th></tr>
        <?php $logs=$db->query("SELECT * FROM admin_logins ORDER BY id DESC LIMIT 20"); while($log=$logs->fetchArray()): $u=$db->querySingle("SELECT email FROM users WHERE id={$log['user_id']}",true); ?>
        <tr><td><?php echo $log['user_id']; ?></td><td><?php echo $u['email']??'N/A'; ?></td><td><?php echo $log['login_time']; ?></td></tr>
        <?php endwhile; ?>
        </table>
    </div>
    <?php endif; ?>
    
    <?php if($admin_tab=='funds'): ?>
    <div class="wallet-card"><h3>Payment Requests</h3>
    <table class="admin-table"><tr><th>ID</th><th>User</th><th>Amount</th><th>UTR</th><th>Status</th><th>Action</th></tr>
    <?php $funds=$db->query("SELECT * FROM fund_requests ORDER BY id DESC"); while($f=$funds->fetchArray()): $u=$db->querySingle("SELECT name,email FROM users WHERE id={$f['user_id']}",true); ?>
    <tr><td><?php echo $f['id']; ?></td><td><?php echo ($u['name']??$u['email']); ?> (ID:<?php echo $f['user_id']; ?>)</td><td>₹<?php echo $f['amount']; ?></td><td><?php echo htmlspecialchars($f['utr']); ?></td><td><?php echo $f['status']; ?></td>
    <td><?php if($f['status']=='pending'){ ?><a href="?admin=1&approve_fund=<?php echo $f['id']; ?>" class="approve-btn">Approve</a> <a href="?admin=1&reject_fund=<?php echo $f['id']; ?>" class="reject-btn">Reject</a><?php }else{ echo '-'; } ?></td></tr>
    <?php endwhile; ?>
    </table></div>
    <?php endif; ?>
    
    <?php if($admin_tab=='orders'): ?>
    <div class="wallet-card"><h3>All Orders</h3>
    <table class="admin-table"><tr><th>ID</th><th>User</th><th>Service</th><th>Link</th><th>Qty</th><th>Total</th><th>Status</th><th>Action</th></tr>
    <?php $orders=$db->query("SELECT * FROM orders ORDER BY id DESC"); while($o=$orders->fetchArray()): $u=$db->querySingle("SELECT name,email FROM users WHERE id={$o['user_id']}",true); ?>
    <tr><td><?php echo $o['id']; ?></td><td><?php echo ($u['name']??$u['email']); ?> (ID:<?php echo $o['user_id']; ?>)</td><td><?php echo $o['service']; ?></td><td><?php echo $o['link']; ?></td><td><?php echo $o['quantity']; ?></td><td>₹<?php echo $o['total']; ?></td><td><?php echo $o['status']; ?></td>
    <td><?php if($o['status']=='pending'){ ?><a href="?admin=1&complete_order=<?php echo $o['id']; ?>" class="complete-btn">Complete</a><?php }else{ echo '-'; } ?></td></tr>
    <?php endwhile; ?>
    </table></div>
    <?php endif; ?>
    
    <?php if($admin_tab=='users'): ?>
    <div class="wallet-card"><h3>All Users</h3>
    <table class="admin-table"><tr><th>ID</th><th>Name</th><th>Email</th><th>Wallet</th><th>Action</th></tr>
    <?php $users=$db->query("SELECT * FROM users ORDER BY id DESC"); while($u=$users->fetchArray()): ?>
    <tr><td><?php echo $u['id']; ?></td><td><?php echo htmlspecialchars($u['name']??'N/A'); ?></td><td><?php echo $u['email']; ?></td><td>₹<?php echo number_format($u['wallet'],2); ?></td>
    <td><form method="post" style="display:flex;gap:5px;"><input type="hidden" name="user_id" value="<?php echo $u['id']; ?>"><input type="number" name="amount" placeholder="Amount" style="width:80px;padding:5px;"><button type="submit" name="add_cash" style="padding:5px 10px;">Add Cash</button></form></td></tr>
    <?php endwhile; ?>
    </table></div>
    <?php endif; ?>
    
    <?php if($admin_tab=='broadcast'): ?>
    <div class="wallet-card"><h3>Broadcast Notification</h3>
    <form method="post"><textarea name="broadcast_msg" rows="4" style="width:100%;padding:10px;background:#1a1a1a;border:1px solid #9b59b6;color:#fff;"></textarea><button type="submit" name="broadcast" style="margin-top:10px;">Send Broadcast</button></form></div>
    <?php endif; ?>
</div>

<?php elseif(!isset($_SESSION['user_id'])): ?>
<!-- LOGIN PAGE -->
<div class="login-page">
    <div class="login-card">
        <img src="<?php echo $venom_logo; ?>" class="logo-img">
        <div id="g_id_onload" data-client_id="369043602918-qsp4f4olbtmoksudfp8fnbuj8g39t8d0.apps.googleusercontent.com" data-callback="handleGoogleLogin" data-auto_prompt="false"></div>
        <div class="g_id_signin" data-type="standard" data-size="large"></div>
        <hr style="margin:15px 0;">
        <form method="post"><input type="email" name="email" placeholder="Email Address" required><input type="password" name="password" placeholder="Password" required><button type="submit" name="login">Login</button></form>
        <div class="switch" onclick="showSignup()">New here? <span>Create account</span></div>
        <div id="signupForm" style="display:none;margin-top:20px"><form method="post"><input type="text" name="name" placeholder="Full Name" required><input type="email" name="email" placeholder="Email Address" required><input type="password" name="password" placeholder="Password" required><button type="submit" name="signup">Create Account</button></form></div>
        <a href="#" onclick="showAdminLogin()" class="admin-link">Admin Panel</a>
    </div>
</div>
<div id="adminLoginPopup" class="popup" style="display:none;"><div class="small-popup-card"><h3 style="color:#9b59b6">Admin Login</h3><form method="post"><input type="password" name="admin_key" placeholder="Enter Admin Key" required><button type="submit" name="admin_login">Login as Admin</button><button type="button" onclick="closeAdminLogin()" style="margin-top:10px;background:#333;">Cancel</button></form><?php if(isset($admin_error)) echo '<p style="color:#ff4444;">'.$admin_error.'</p>'; ?></div></div>
<script>
function handleGoogleLogin(r){var f=document.createElement('form');f.method='POST';var i=document.createElement('input');i.type='hidden';i.name='google_credential';i.value=r.credential;f.appendChild(i);document.body.appendChild(f);f.submit();}
function showSignup(){document.getElementById('signupForm').style.display='block';}
function showAdminLogin(){document.getElementById('adminLoginPopup').style.display='flex';}
function closeAdminLogin(){document.getElementById('adminLoginPopup').style.display='none';}
</script>

<?php else: ?>
<!-- USER DASHBOARD -->
<div class="dashboard">
    <div class="navbar">
        <div class="menu-icon" onclick="toggleSidebar()">☰</div>
        <img src="<?php echo $venom_logo; ?>" class="navbar-logo">
        <div>ID: <?php echo $user['id']; ?></div>
    </div>

    <div class="sidebar" id="sidebar">
        <div class="close-sidebar" onclick="toggleSidebar()">✕</div>
        <div style="text-align:center;margin:20px 0"><div style="background:#9b59b6;width:80px;height:80px;border-radius:50%;margin:0 auto;display:flex;align-items:center;justify-content:center;font-size:40px;">👤</div><p><strong><?php echo htmlspecialchars($user['name']??$user['email']); ?></strong></p></div>
        <div class="menu-item" onclick="showOrdersPage()">Order History</div>
        <div class="menu-item" onclick="showNotificationsPage()">Notifications</div>
        <div class="menu-item" onclick="showAddFundsPage()">Add Funds</div>
        <div class="menu-item" onclick="showFundsHistoryPage()">Fund Requests</div>
        <div class="menu-item" onclick="window.location.href='?logout=1'">Logout</div>
    </div>

    <div class="top-menu">
        <button onclick="showOrdersPage()">Order History</button>
        <button onclick="showNotificationsPage()">Notifications</button>
        <button onclick="showAddFundsPage()">Add Funds</button>
        <button onclick="showFundsHistoryPage()">Fund Requests</button>
    </div>

    <div class="wallet-card">
        <p>Wallet Balance</p>
        <div class="wallet-amount">₹<?php echo number_format($user['wallet'],2); ?></div>
        <button onclick="showAddFundsPage()" style="margin-top:15px;width:auto;padding:8px 25px;">+ Add Funds</button>
    </div>

    <!-- Place New Order Image -->
    <img src="<?php echo $place_order_img; ?>" class="place-order-img" alt="Place New Order">

    <!-- Instagram & Telegram Buttons Side by Side -->
    <div class="platform-btns">
        <div class="platform-btn" onclick="selectPlatform('Instagram')">
            <img src="<?php echo $instagram_icon; ?>" class="platform-icon">
            <span>Instagram</span>
        </div>
        <div class="platform-btn" onclick="selectPlatform('Telegram')">
            <img src="<?php echo $telegram_icon; ?>" class="platform-icon">
            <span>Telegram</span>
        </div>
    </div>

    <div id="orderForm" style="display:none;">
        <select id="categorySelect" class="service-select">
            <option value="">Select Category</option>
        </select>
        <select id="serviceSelect" class="service-select">
            <option value="">Select Service</option>
        </select>
        <input type="text" id="linkInput" placeholder="Profile/Post Link" class="service-select">
        <input type="number" id="quantityInput" placeholder="Quantity" class="service-select" oninput="updateTotal()">
        <div id="totalDisplay" class="total-display"></div>
        <button onclick="placeOrder()">Place Order</button>
    </div>

    <!-- Telegram Support Button - Fixed Bottom Right -->
    <a href="https://t.me/venomx_here" class="telegram-fixed" target="_blank">
        📞 Telegram Support
    </a>
</div>

<!-- Order History Page -->
<div id="ordersPage" class="page-popup"><div class="popup-card"><h3 style="color:#9b59b6;text-align:center;">Order History</h3><?php $orders=$db->query("SELECT * FROM orders WHERE user_id=".$user['id']." ORDER BY id DESC"); $hasOrder=false; while($o=$orders->fetchArray()){ $hasOrder=true; echo "<div class='order-item'><strong>{$o['service']}</strong><br>Qty: {$o['quantity']} | Total: ₹{$o['total']} | Status: {$o['status']}<br><small>{$o['created_at']}</small></div>"; } if(!$hasOrder) echo "<p style='text-align:center;padding:20px;'>No orders yet</p>"; ?><button onclick="closeOrdersPage()" style="margin-top:15px;">Close</button></div></div>

<div id="notificationsPage" class="page-popup"><div class="popup-card"><h3 style="color:#9b59b6;text-align:center;">Notifications</h3><?php $notif=$db->query("SELECT * FROM notifications WHERE user_id=".$user['id']." ORDER BY id DESC"); $hasNotif=false; while($n=$notif->fetchArray()){ $hasNotif=true; echo "<div class='notif-item'><strong>{$n['message']}</strong><br><small>{$n['created_at']}</small></div>"; } if(!$hasNotif) echo "<p style='text-align:center;padding:20px;'>No notifications</p>"; ?><button onclick="closeNotificationsPage()" style="margin-top:15px;">Close</button></div></div>

<div id="fundsHistoryPage" class="page-popup"><div class="popup-card"><h3 style="color:#9b59b6;text-align:center;">Fund Requests</h3><?php $funds=$db->query("SELECT * FROM fund_requests WHERE user_id=".$user['id']." ORDER BY id DESC"); $hasFund=false; while($f=$funds->fetchArray()){ $hasFund=true; echo "<div class='order-item'>💰 ₹{$f['amount']}<br>UTR: {$f['utr']}<br>Status: <strong>{$f['status']}</strong><br><small>{$f['created_at']}</small></div>"; } if(!$hasFund) echo "<p style='text-align:center;padding:20px;'>No fund requests</p>"; ?><button onclick="closeFundsHistoryPage()" style="margin-top:15px;">Close</button></div></div>

<div id="addFundsPage" class="page-popup"><div class="popup-card"><h3 style="color:#9b59b6;text-align:center;">Add Funds</h3><p style="text-align:center;color:#ff4444;">Minimum ₹10</p><div class="bonus-btns"><button class="bonus-btn" onclick="setAmount(10)">₹10</button><button class="bonus-btn" onclick="setAmount(50)">₹50</button><button class="bonus-btn" onclick="setAmount(100)">₹100</button></div><input type="number" id="fundsAmount" placeholder="Custom amount (Min ₹10)"><button onclick="generateFundsQR()">Proceed to Pay</button><div style="font-size:12px;color:#aaa;text-align:center;margin-top:10px;">Please use your own bank account</div><button onclick="closeAddFundsPage()" style="margin-top:15px;background:#333;">Cancel</button></div></div>

<div id="qrPopup" class="popup"><div class="small-popup-card"><h3 style="color:#9b59b6">Scan & Pay</h3><img id="qrImage" src="" style="width:100%;max-width:250px;margin:10px auto;background:#fff;padding:15px;border-radius:15px;"><p id="qrAmount" style="font-size:18px;font-weight:bold;"></p><p>UPI: <strong>vanshx44@airtel</strong></p><input type="text" id="utrInput" placeholder="Enter UTR Number"><button onclick="submitFundRequest()">Submit</button><button onclick="closePopup('qrPopup')">Cancel</button></div></div>

<script>
let selectedAmount=0;
const categories=<?php echo json_encode($all_categories); ?>;
let selectedPlatform='';

function toggleSidebar(){document.getElementById('sidebar').classList.toggle('open');}
function showOrdersPage(){document.getElementById('ordersPage').style.display='block';}
function closeOrdersPage(){document.getElementById('ordersPage').style.display='none';}
function showNotificationsPage(){document.getElementById('notificationsPage').style.display='block';}
function closeNotificationsPage(){document.getElementById('notificationsPage').style.display='none';}
function showFundsHistoryPage(){document.getElementById('fundsHistoryPage').style.display='block';}
function closeFundsHistoryPage(){document.getElementById('fundsHistoryPage').style.display='none';}
function showAddFundsPage(){document.getElementById('addFundsPage').style.display='block';}
function closeAddFundsPage(){document.getElementById('addFundsPage').style.display='none';}
function closePopup(id){document.getElementById(id).style.display='none';}

function selectPlatform(p){
    selectedPlatform=p;
    document.getElementById('orderForm').style.display='block';
    let catSelect=document.getElementById('categorySelect');
    catSelect.innerHTML='<option value="">Select Category</option>';
    for(let cat in categories){
        if((p==='Instagram'&&cat.includes('Instagram'))||(p==='Telegram'&&cat.includes('Telegram'))){
            let opt=document.createElement('option');
            opt.value=cat;opt.text=cat;
            catSelect.appendChild(opt);
        }
    }
    document.getElementById('serviceSelect').innerHTML='<option value="">Select Service</option>';
}
document.getElementById('categorySelect').addEventListener('change',function(){
    let servSelect=document.getElementById('serviceSelect');
    servSelect.innerHTML='<option value="">Select Service</option>';
    let services=categories[this.value]||[];
    services.forEach(s=>{
        let opt=document.createElement('option');
        opt.value=s.name;
        opt.setAttribute('data-price',s.price);
        opt.text=s.name+' - ₹'+s.price+'/1000';
        servSelect.appendChild(opt);
    });
    updateTotal();
});
document.getElementById('serviceSelect').addEventListener('change',updateTotal);
document.getElementById('quantityInput').addEventListener('input',updateTotal);
function updateTotal(){
    let price=parseFloat(document.getElementById('serviceSelect').selectedOptions[0]?.getAttribute('data-price')||0);
    let qty=parseFloat(document.getElementById('quantityInput').value)||0;
    let total=(price/1000)*qty;
    document.getElementById('totalDisplay').innerHTML='💰 Total Amount: ₹'+total.toFixed(2);
}
function placeOrder(){
    let category=document.getElementById('categorySelect').value;
    let service=document.getElementById('serviceSelect').value;
    let link=document.getElementById('linkInput').value;
    let quantity=document.getElementById('quantityInput').value;
    let price=parseFloat(document.getElementById('serviceSelect').selectedOptions[0]?.getAttribute('data-price')||0);
    if(!category||!service||!link||!quantity){alert('Please fill all fields');return;}
    let form=document.createElement('form');form.method='POST';
    form.innerHTML='<input type="hidden" name="platform" value="'+selectedPlatform+'"><input type="hidden" name="category" value="'+category+'"><input type="hidden" name="service" value="'+service+'"><input type="hidden" name="link" value="'+link+'"><input type="hidden" name="quantity" value="'+quantity+'"><input type="hidden" name="price" value="'+price+'"><input type="hidden" name="place_order" value="1">';
    document.body.appendChild(form);form.submit();
}
function setAmount(amt){document.getElementById('fundsAmount').value=amt;}
function generateFundsQR(){
    let amt=parseFloat(document.getElementById('fundsAmount').value);
    if(!amt||amt<10){alert('Minimum ₹10');return;}
    selectedAmount=amt;
    document.getElementById('addFundsPage').style.display='none';
    document.getElementById('qrImage').src='https://api.qrserver.com/v1/create-qr-code/?size=250x250&data=upi://pay?pa=vanshx44@airtel&pn=VENOMX&am='+selectedAmount+'&cu=INR';
    document.getElementById('qrAmount').innerHTML='₹'+selectedAmount;
    document.getElementById('qrPopup').style.display='flex';
}
function submitFundRequest(){
    let utr=document.getElementById('utrInput').value;
    if(!utr){alert('Enter UTR Number');return;}
    let form=document.createElement('form');form.method='POST';
    form.innerHTML='<input type="hidden" name="amount" value="'+selectedAmount+'"><input type="hidden" name="utr" value="'+utr+'"><input type="hidden" name="add_funds_req" value="1">';
    document.body.appendChild(form);form.submit();
}
</script>
<?php endif; ?>
</body>
</html>