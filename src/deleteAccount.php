<?php
require_once __DIR__ . '/include.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) session_start();

// Debugging: Log session status
error_log("Session status: " . session_status());
error_log("Session data: " . print_r($_SESSION, true));


$discord_id = $_SESSION['discord_id'] ?? null;
if (!$discord_id) {
   # http_response_code(403);
   header("Location: ./login.php?url=./deleteAccount.php");
   die();
}

print_r($aUser);

if (((@$_POST['yes'] == true) && @$_POST['delkey']) && (@$_SESSION['delkey'] == @$_POST['delkey']))
{
   echo "DELETE STUFF";


  require('./wordpress/wp-load.php');
 include('./wordpress/wp-admin/includes/user.php');  
$wpUser = get_user_by('login',$aUser['username']);
die($wpUser );
if ($wpUser = get_user_by('login',$aUser['username'])) {
#  print_r($wpUser);  
     wp_delete_user($wpUser->ID);
  }
  #del_user($aUser['discord_id']);
  del_cookieSession();
  global $db;
  $db->query("delete from `users` where `discord_id` = '".$aUser['discord_id']."'");
  session_destroy();
  kick($aUser['discord_id']);
  echo "account deleted";

} else {
$delkey = MD5(microtime());

$_SESSION['delkey'] = $delkey;
 echo '<html>';
 echo '<form action="/deleteAccount.php" method="post">';
 echo '<input type="hidden" name="delkey" value="'.$delkey.'">';
 echo 'Yes delete my account<input type="checkbox" name="yes"><br>';
 echo '<input type="submit" value="DELETE ACCOUNT">';
 echo '</form></html>'; 
}
