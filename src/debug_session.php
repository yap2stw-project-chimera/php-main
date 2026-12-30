<?php
require_once __DIR__ . '/include.php';
echo "<h1>Session Debug Info</h1>";
echo "<pre>";
print_r($_SESSION);
echo "</pre>";


if($_SESSION['access_token']) {
  $discorduser = apiRequest($apiURLBase);
print_r($discorduser);
  if (get_username($discorduser->id) == null) {
 echo "bar";
$_SESSION['discord_id'] = $discorduser->id;
$_SESSION['email'] = $discorduser->email;
  
  $aUser = set_cookieSession($discorduser->id);

}
  $aRoles = get_roles($discorduser->id);
print_r($aRoles);
}

