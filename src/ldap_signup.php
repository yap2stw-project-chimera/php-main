<?php
include(__DIR__ . "/include.php");
ini_set('max_execution_time', 300);
error_reporting(E_ALL);

$quota = "200";
// ---------------- HELPERS ----------------
function send_verification_email($to, $username, $code) {
    $subject = "Your verification code for yetanotherprojecttosavetheworld.org";
    $message = "Hello $username,\n\nYour verification code is: $code\n\nThis code expires in 15 minutes.\n\nIf you did not request this, ignore this message.\n\n--\nno-reply@yetanotherprojecttosavetheworld.org";
    $headers = "From: noreply@yetanotherprojecttosavetheworld.org\r\n" .
               "Reply-To: noreply@yetanotherprojecttosavetheworld.org\r\n" .
               "X-Mailer: PHP/" . phpversion();
    return mail($to, $subject, $message, $headers);
}

function ldap_hash_password_ssha($password) {
    $salt = random_bytes(4);
    $sha = sha1($password . $salt, true) . $salt;
    return '{SSHA}' . base64_encode($sha);
}

// ---------------- RULES STEP ----------------
if (empty($_SESSION['accepted_rules'])) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['rules_submit'])) {
        $q = $db->query("SELECT id, rule_text, must_answer, is_required FROM the_rules WHERE is_always = 1");
        $always = $db->fetchAll($q);
        $q2 = $db->query("SELECT id, rule_text, must_answer, is_required FROM the_rules WHERE is_always = 0");
        $optional = $db->fetchAll($q2);
        shuffle($optional);
        $random_optional = array_slice($optional, 0, 6);
        $ruleset = array_merge($always, $random_optional);

        $_SESSION['rule_mapping'] = [];
        foreach ($ruleset as $rule) {
            $rand_key = bin2hex(random_bytes(8));
            $_SESSION['rule_mapping'][$rand_key] = [
                'id' => (int)$rule['id'],
                'must_answer' => $rule['must_answer'],
                'is_required' => (int)$rule['is_required']
            ];
        }

        echo '<h3>Please answer the rules (agree / disagree):</h3><form method="post">';
        foreach ($_SESSION['rule_mapping'] as $rand_key => $info) {
            $r = $db->fetchArray($db->query("SELECT rule_text FROM the_rules WHERE id = ?", $info['id']));
            $rule_text = htmlspecialchars($r['rule_text'] ?? '');
            echo "<div style='margin-bottom:12px;'><p>$rule_text</p>
                <label><input type='radio' name='rule[$rand_key]' value='agree' required> Agree</label>
                &nbsp;
                <label><input type='radio' name='rule[$rand_key]' value='disagree' required> Disagree</label>
            </div>";
        }
        echo '<input type="hidden" name="rules_submit" value="1">
              <button type="submit">Continue</button></form>';
        exit();
    }

    // validate answers
    foreach ($_SESSION['rule_mapping'] as $rand_key => $info) {
        if (!isset($_POST['rule'][$rand_key])) die("You must answer all rules.");
        $answer = $_POST['rule'][$rand_key];
        if ($info['is_required']) {
            if ($info['must_answer'] === 'agree' && $answer !== 'agree') die("You must agree to a mandatory rule.");
            if ($info['must_answer'] === 'disagree' && $answer !== 'disagree') die("You must disagree to a mandatory rule.");
        }
    }
    $_SESSION['accepted_rules'] = true;
}

// ---------------- SIGNUP FORM STEP ----------------
if (empty($_SESSION['pending_signup']) && ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['signup_submit']))) {
    echo '<h3>Create account (no Discord required)</h3>';
    echo '<form method="post">
            <label>Username: <input type="text" name="username" required></label><br><br>
            <label>Email: <input type="email" name="email" required></label><br><br>
            <label>Password: <input type="password" name="password" required></label><br><br>
            <label>Confirm password: <input type="password" name="password_confirm" required></label><br><br>
            <input type="hidden" name="signup_submit" value="1">
            <button type="submit">Send verification code</button>
          </form>';
    exit();
}

// ---------------- GENERATE VERIFICATION CODE ----------------
if (empty($_SESSION['pending_signup']) && !empty($_POST['signup_submit'])) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    if (!$username || !$email || !$password) die("All fields required.");
    if ($password !== $password_confirm) die("Passwords do not match.");
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) die("Invalid email address.");
    if (!preg_match('/^[A-Za-z]{1}[A-Za-z0-9\-_]{2,49}[A-Za-z0-9]{1}$/', $username)) die("Invalid username format.");

    $q = $db->query("SELECT id FROM users WHERE UPPER(name) = UPPER(?) OR email = ? LIMIT 1", $username, $email);
    if ($db->fetchArray($q)) die("Username or email already in use.");

    $_SESSION['pending_signup'] = ['username'=>$username,'email'=>$email,'password'=>$password];
    $code = random_int(100000,999999);
    $_SESSION['email_verification'] = ['code'=> (string)$code, 'expires'=> time()+900];

    if (!send_verification_email($email,$username,$code)) {
        unset($_SESSION['pending_signup'], $_SESSION['email_verification']);
        die("Failed to send verification email.");
    }

    echo "<p>Verification code sent to " . htmlspecialchars($email) . "</p>";
    echo '<form method="post">
            <label>Enter verification code: <input type="text" name="verification_code" required></label>
            <input type="hidden" name="verify_submit" value="1">
            <button type="submit">Verify</button>
          </form>';
    exit();
}

// ---------------- VERIFICATION & LDAP CREATION ----------------
if (!empty($_POST['verify_submit']) && !empty($_SESSION['pending_signup'])) {
    $entered = trim($_POST['verification_code'] ?? '');
    $stored = $_SESSION['email_verification'] ?? null;
    if (!$stored || time()>$stored['expires'] || $entered!==$stored['code']) {
        unset($_SESSION['pending_signup'], $_SESSION['email_verification']);
        die("Invalid or expired code.");
    }

    $username = $_SESSION['pending_signup']['username'];
    $email    = $_SESSION['pending_signup']['email'];
    $password = $_SESSION['pending_signup']['password'];

    // Insert into DB
    $ok = set_username($username,0,$email);
    if (!$ok) die("DB insert failed.");
    $user_id = $db->lastInsertID() ?: $db->fetchArray($db->query("SELECT id FROM users WHERE name=? LIMIT 1",$username))['id'];

    $ldap = get_ldap_connection();
    $user_dn = "uid={$username},ou=users," . LDAP_BASE_DN;

    $res = @ldap_search($ldap,"ou=users,".LDAP_BASE_DN,"(uid={$username})");
    if (!$res || ldap_count_entries($ldap,$res)==0) {
        $entry = [
            'objectClass'=>['top','person','organizationalPerson','inetOrgPerson','chimeraPerson'],
            'cn'=>$username,
            'sn'=>$username,
            'givenName'=>$username,
            'uid'=>$username,
            'mail'=>$email,
            'userPassword'=>ldap_hash_password_ssha($password),
            'quota' => $quota
        ];
        if (!@ldap_add($ldap,$user_dn,$entry)) {
            $db->query("DELETE FROM users WHERE id=?",$user_id);
            die("Failed to create LDAP user: ".ldap_error($ldap));
        }
    }

    // Add to newMember group
    $group_dn = "cn=newMember,ou=groups,".LDAP_BASE_DN;
    $group_exists = @ldap_search($ldap,"ou=groups,".LDAP_BASE_DN,"(cn=newMember)");
    if ($group_exists && ldap_count_entries($ldap,$group_exists)>0) {
        @ldap_mod_add($ldap,$group_dn,['member'=>[$user_dn]]);
    } else {
        die("LDAP group newMember missing!");
    }
    ldap_unbind($ldap);

    // DB role assignment
    $roleRow = $db->fetchArray($db->query("SELECT id FROM roles WHERE name='newMember' LIMIT 1"));
    if ($roleRow && isset($roleRow['id'])) {
        $db->query("INSERT INTO user_roles(user_id,role_id) VALUES(?,?)",$user_id,$roleRow['id']);
    }

// ---------------- OPTIONAL WORDPRESS ----------------
if (!empty($wordpress_enabled) && function_exists('create_wordpress_user')) {
    $wp_result = create_wordpress_user($_SESSION['username_set'], $_SESSION['email'] ?? '', "subscriber");
    echo $wp_result
        ? "<p>WordPress account created successfully.</p>"
        : "<p>Failed to create WordPress account.</p>";
}


    set_user_session_by_uid($username);
    set_cookieSession($username);
    unset($_SESSION['pending_signup'],$_SESSION['email_verification'],$_SESSION['rule_mapping']);
    $_SESSION['signup_complete']=true;

    echo "<p>Account created and verified. Welcome, ".htmlspecialchars($username).".</p>";
    echo '<p><a href="/ch_sys/">Continue</a></p>';
    exit();
}

die("Unexpected flow state.");
