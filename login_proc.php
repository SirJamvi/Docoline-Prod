<?php
/**
 * ========================================================================
 * HYBRID LOGIN SYSTEM - LDAP + LOCAL DATABASE
 * ========================================================================
 * Features:
 * - Primary: LDAP/Active Directory authentication (Corporate credentials)
 * - Fallback: Local database password authentication
 * - Security: Prepared statements (SQL injection protection)
 * - Security: Session regeneration (session fixation protection)
 * - Password: Supports both plain-text and hashed passwords
 * ========================================================================
 */

session_start(); // Starting Session

include 'koneksi.php'; // Database connection

// ========================================================================
// STEP 1: VALIDATE FORM SUBMISSION
// ========================================================================
if (!isset($_POST['username']) || !isset($_POST['password'])) {
    header("Location: login.php?error=Please submit the login form");
    exit();
}

// ========================================================================
// STEP 2: SANITIZE INPUT
// ========================================================================
// Maintain the "gzb" trim logic from original code
$username = addslashes(trim(strtolower($_POST['username']), "gzb"));
$password = addslashes(trim($_POST['password']));

// ========================================================================
// STEP 3: VALIDATE INPUT NOT EMPTY
// ========================================================================
if (empty($username) || empty($password)) {
    header("Location: login.php?error=Username and Password are required!");
    exit();
}

// ========================================================================
// STEP 4: PREPARE LDAP CREDENTIALS
// ========================================================================
$ldap_hostname = "ldap://ASIASHARP.com:389";
$ldap_username = "GZB" . $username . "@ASIASHARP.COM";
$ldap_password = $password;

// ========================================================================
// STEP 5: ATTEMPT LDAP AUTHENTICATION (PRIMARY METHOD)
// ========================================================================
$ldap_authenticated = false;
$ldap_connection = @ldap_connect($ldap_hostname);

if ($ldap_connection) {
    // Set LDAP options for better compatibility
    ldap_set_option($ldap_connection, LDAP_OPT_PROTOCOL_VERSION, 3);
    ldap_set_option($ldap_connection, LDAP_OPT_REFERRALS, 0);
    
    // Attempt LDAP bind
    $ldapbind = @ldap_bind($ldap_connection, $ldap_username, $ldap_password);
    
    if ($ldapbind) {
        $ldap_authenticated = true;
        @ldap_unbind($ldap_connection); // Close LDAP connection
    }
}

// ========================================================================
// STEP 6: FETCH USER FROM DATABASE (Required for both LDAP and DB auth)
// ========================================================================
$query = "SELECT * FROM users WHERE username = ?";
$stmt = mysqli_prepare($link, $query);

if (!$stmt) {
    header("Location: login.php?error=Database query failed. Please try again later.");
    exit();
}

mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

// Check if user exists in database
if (!$data) {
    header("Location: login.php?error=Your account doesn't exist! Please contact administrator.");
    exit();
}

// ========================================================================
// STEP 7: VERIFY AUTHENTICATION (LDAP or LOCAL PASSWORD)
// ========================================================================
$authentication_success = false;
$auth_method = "";

if ($ldap_authenticated) {
    // ✅ LDAP authentication successful
    $authentication_success = true;
    $auth_method = "LDAP";
    
} else {
    // ⚠️ LDAP failed, try LOCAL DATABASE password
    
    // Support both plain-text and hashed passwords
    if ($password === $data['password']) {
        // Plain-text password match
        $authentication_success = true;
        $auth_method = "Database (Plain)";
        
    } elseif (password_verify($password, $data['password'])) {
        // Hashed password match
        $authentication_success = true;
        $auth_method = "Database (Hash)";
    }
}

// ========================================================================
// STEP 8: HANDLE AUTHENTICATION RESULT
// ========================================================================
if ($authentication_success) {
    // ✅ LOGIN SUCCESSFUL
    
    // Set session variables
    $_SESSION['username'] = $data['username'];
    $_SESSION['name'] = $data['name'];
    $_SESSION['email'] = $data['email'];
    $_SESSION['section'] = $data['section'];
    $_SESSION['state'] = $data['state'];
    $_SESSION['level'] = isset($data['level']) ? $data['level'] : '';
    $_SESSION['user_authentication'] = "valid";
    $_SESSION['auth_method'] = $auth_method; // Track which method was used (for debugging)
    
    // Security: Regenerate session ID to prevent session fixation attacks
    session_regenerate_id();
    
    // Optional: Log successful login
    // error_log("User '{$username}' logged in via {$auth_method}");
    
    // Redirect to main page
    header("Location: index_login.php");
    exit();
    
} else {
    // ❌ LOGIN FAILED - Both LDAP and Database password incorrect
    header("Location: login.php?error=Your Password is Incorrect!");
    exit();
}

// ========================================================================
// END OF AUTHENTICATION PROCESS
// ========================================================================
?>