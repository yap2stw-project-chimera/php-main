<?php
$dbhost = 'localhost';
$dbuser = 'dragon';
$dbpass = 'lowlow';
$dbname = 'awoawo';

$nc_salt = 'salt';

define('NC_URL', 'https://nextcloud.awoawo.org');
define('OAUTH2_CLIENT_ID', '');
define('LOGIN_REDIRECT', 'https://www.awoawo.org/ch_sys/login.php');
define('OAUTH2_CLIENT_SECRET', '');
define('LOGIN_REDIRECT_SIGNUP', 'https://www.awoawo.org/ch_sys/signup.php');


$authorizeURL = 'https://discord.com/api/oauth2/authorize';
$tokenURL = 'https://discord.com/api/oauth2/token';
$apiURLBase = 'https://discord.com/api/users/@me';

$wordpress_enabled = true;
$wordpress_api_url = 'https://www.awoawo.org/wp-json/internal-groups/v1';
$wordpress_api_token = '';

$mcp_auth_key = "";

define('LDAP_HOST', 'ldap://localhost');
define('LDAP_ADMIN_DN', 'cn=admin,dc=awoawo,dc=org');
define('LDAP_ADMIN_PASS', '');
define('LDAP_BASE_DN', 'dc=awoawo,dc=org');

$api_token = '';

// --- Global Home Assistant configuration ---
$ha_url = "http://127.0.0.1:8123";
$ha_token = "";

$assist = "/opt/awoawo/llm/cmdline-assist/assist.py";

$redis_password = "";
