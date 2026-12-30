<?php
require_once 'include.php';
checkRoles('aurum_connected');

date_default_timezone_set('UTC');
$user_id = $_SESSION['user_id'];

// Fetch user tokens
$tokens = $db->query("SELECT id, created_at FROM hass_publish_tokens WHERE user_id=?", $user_id)->fetchAll();

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
   $template_id = (int) ($_POST['template_id'] ?? 0);
   $form_type = $_POST['form_type'] ?? '';

// Token management
if ($form_type === 'token') {
   $action = $_POST['action'] ?? '';

   if ($action === 'create') {
       $new_token = bin2hex(random_bytes(16));
       $db->query("INSERT INTO hass_publish_tokens (user_id, token, created_at) VALUES (?,?,NOW())", $user_id, $new_token);
       $_SESSION['new_token'] = $new_token;
   }

   if ($action === 'delete') {
       $token_id = (int)($_POST['token_id'] ?? 0);
       if ($token_id > 0) {
           $db->query("DELETE FROM hass_publish_tokens WHERE id=? AND user_id=?", $token_id, $user_id);
       }
   }

   header("Location: hass_publish_members.php");
   exit;
}

   if ($form_type === 'trigger_delete') {
      $delete_id = (int)($_POST['delete_id'] ?? 0);
      $trigger_type = $_POST['trigger_type'] ?? '';

      if ($delete_id > 0) {
          if ($trigger_type === 'time') {
              $db->query("DELETE FROM hass_user_item_trigger_time WHERE id=? AND user_id=?", $delete_id, $user_id);
          } elseif ($trigger_type === 'calendar') {
              $db->query("DELETE FROM hass_user_item_trigger_calendar WHERE id=? AND user_id=?", $delete_id, $user_id);
          }
      }

      header("Location: hass_publish_members.php");
      exit;
   }



// Update visibility
if ($form_type === 'item') {
   $visibility = $_POST['visibility'] ?? 'private';


   $db->query("SELECT id FROM hass_user_item_settings WHERE user_id=? AND template_id=?", $user_id, $template_id);
   $setting = $db->fetch();
   if ($setting && isset($setting['id'])) {
       $db->query("UPDATE hass_user_item_settings SET visibility=? WHERE id=?", $visibility, $setting['id']);
   } else {
       $db->query("INSERT INTO hass_user_item_settings (user_id, template_id, visibility) VALUES (?,?,?)", $user_id, $template_id, $visibility);
   }

   header("Location: hass_publish_members.php");
   exit;
}

// Time trigger
if ($form_type === 'time') {
   $day = $_POST['day'] ?? null;
   $start_time = $_POST['start_time'] ?? null;
   $end_time = $_POST['end_time'] ?? null;

   if ($day && $start_time && $end_time) {
       $db->query("INSERT INTO hass_user_item_trigger_time (user_id, template_id, day, start_time, end_time) VALUES (?,?,?,?,?)",
           $user_id, $template_id, $day, $start_time, $end_time);
   }

   header("Location: hass_publish_members.php");
   exit;
}

// Calendar trigger
if ($form_type === 'calendar') {
   $calendar_event_id = (int)($_POST['calendar_event_id'] ?? 0);
   $mode = $_POST['mode'] ?? 'ON';

   if ($calendar_event_id) {
       $db->query("INSERT INTO hass_user_item_trigger_calendar (user_id, template_id, calendar_event_id, mode) VALUES (?,?,?,?)",
           $user_id, $template_id, $calendar_event_id, $mode);
   }

   header("Location: hass_publish_members.php");
   exit;
}

// Test visibility
if ($form_type === 'test') {
   $db->query("SELECT * FROM hass_publish_user_items WHERE template_id=? AND user_id=?", $template_id, $user_id);
   $item = $db->fetch();

   if ($item) {
       $now = new DateTime();
       $today = $now->format('D');
       $time = $now->format('H:i:s');
       $current_date = $now->format('Y-m-d H:i:s');

       // Time triggers
       $db->query("SELECT * FROM hass_user_item_trigger_time WHERE user_id=? AND template_id=?", $user_id, $template_id);
       $time_triggers = $db->fetchAll() ?? [];
       $time_active = false;
       $time_details = [];

       foreach ($time_triggers as $trigger) {
           $is_correct_day = ($trigger['day'] === $today);
           $is_correct_time = ($time >= $trigger['start_time'] && $time <= $trigger['end_time']);
           $active = $is_correct_day && $is_correct_time;
           $time_active = $time_active || $active;
           $time_details[] = [
               'day' => $trigger['day'],
               'start' => $trigger['start_time'],
               'end' => $trigger['end_time'],
               'active' => $active,
               'reason' => $active ? "Active" : (!$is_correct_day ? "Wrong day" : "Outside time range")
           ];
       }

       // Calendar triggers
       $db->query("
           SELECT ct.*, e.title, e.start, e.end  
           FROM hass_user_item_trigger_calendar ct
           JOIN chcal_events e ON e.id = ct.calendar_event_id
           WHERE ct.user_id=? AND ct.template_id=?", $user_id, $template_id);
       $calendar_triggers = $db->fetchAll() ?? [];
       $calendar_show = false;
       $calendar_details = [];

       foreach ($calendar_triggers as $trigger) {
           $start = new DateTime($trigger['start']);
           $end = new DateTime($trigger['end']);
           $within_event = ($now >= $start && $now <= $end);
           $active = ($trigger['mode'] === 'ON') ? $within_event : !$within_event;
           $calendar_show = $calendar_show || $active;
           $calendar_details[] = [
               'title' => $trigger['title'],
               'start' => $trigger['start'],
               'end' => $trigger['end'],
               'mode' => $trigger['mode'],
               'active' => $active,
               'reason' => $active ? "Active" : "Inactive"
           ];
       }

       // Visibility
       $db->query("SELECT visibility FROM hass_user_item_settings WHERE user_id=? AND template_id=?", $user_id, $template_id);
       $setting = $db->fetch();
       $visibility = $setting['visibility'] ?? 'private';

       $effective_visibility = ($visibility === 'restricted' && !($time_active || $calendar_show)) ? 'private' : 'public';
       $trigger_status = ($time_active || $calendar_show) ? 'Trigger active' : 'No active triggers';

       $_SESSION['test_result'] = [
           'item' => $item['entity_id'],
           'base_visibility' => $visibility,
           'effective_visibility' => $effective_visibility,
           'trigger_status' => $trigger_status,
           'time_details' => $time_details,
           'calendar_details' => $calendar_details,
           'current_time' => $current_date
       ];
   }

   header("Location: hass_publish_members.php");
   exit;
}
}

// Show test result
$test_result = $_SESSION['test_result'] ?? null;
unset($_SESSION['test_result']);

// Fetch templates and user items with description included
$items = $db->query("
   SELECT  
       t.id AS template_id,
       t.name AS template_name,
       t.description AS template_description,
       ui.id AS item_id,
       ui.entity_id,
       ui.state,
       ui.data,
       COALESCE(s.visibility,'private') AS visibility
   FROM hass_publish_templates t
   LEFT JOIN hass_publish_user_items ui
          ON ui.template_id=t.id AND ui.user_id=?
   LEFT JOIN hass_user_item_settings s
          ON s.user_id=? AND s.template_id=t.id
   ORDER BY t.id DESC
", $user_id, $user_id)->fetchAll();

// Fetch calendar events
$calendar_events = $db->query("
   SELECT e.id, e.title, e.start, e.end, c.user_id AS owner
   FROM chcal_events e
   LEFT JOIN chcal_calendars c ON e.calendar_id=c.id
   WHERE e.end >= NOW() OR e.end IS NULL
   ORDER BY CASE WHEN c.user_id=? THEN 0 ELSE 1 END, e.start ASC
", $user_id)->fetchAll();

// Load triggers for each template
foreach ($items as &$item) {
   $template_id = $item['template_id'] ?? 0;
   $db->query("SELECT * FROM hass_user_item_trigger_time WHERE user_id=? AND template_id=?", $user_id, $template_id);
   $item['time_triggers'] = $db->fetchAll();

   $db->query("
       SELECT ct.*, e.title, e.start, e.end
       FROM hass_user_item_trigger_calendar ct
       JOIN chcal_events e ON e.id=ct.calendar_event_id
       WHERE ct.user_id=? AND ct.template_id=?", $user_id, $template_id);
   $item['calendar_triggers'] = $db->fetchAll();
}
unset($item);
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>HA Member Dashboard</title>
<style>
body{font-family:Arial;margin:20px;}
table{border-collapse:collapse;width:100%;margin-bottom:20px;}
th,td{border:1px solid #ddd;padding:8px;text-align:left;}
th{background:#f2f2f2;}
.trigger-block{margin-bottom:10px;padding:10px;border:1px dashed #ccc;border-radius:4px;}
.visibility-public{background:#d4edda;}
.visibility-restricted{background:#fff3cd;}
.visibility-private{background:#f8d7da;}
form{margin:0;}
button{margin:2px;}
.test-btn{background:#007bff;color:#fff;}
.add-trigger-btn{background:#28a745;color:#fff;}
.delete-btn{background:#dc3545;color:#fff;}
.test-result{padding:15px;margin-bottom:20px;border:1px solid transparent;border-radius:4px;}
.test-success{color:#155724;background:#d4edda;border-color:#c3e6cb;}
.test-info{color:#0c5460;background:#d1ecf1;border-color:#bee5eb;}
.trigger-details{margin-top:10px;padding:10px;background:#f8f9fa;border-radius:4px;}
.trigger-active{color:#155724;background:#d4edda;}
.trigger-inactive{color:#856404;background:#fff3cd;}
</style>
</head>
<body>
<h1>HA Member Dashboard</h1>

<?php if($test_result): ?>
<div class="test-result test-info">
<h3>Test Result for <?= htmlspecialchars($test_result['item'] ?? '-') ?></h3>
<p><strong>Current Time:</strong> <?= $test_result['current_time'] ?></p>
<p><strong>Base Visibility:</strong> <?= $test_result['base_visibility'] ?></p>
<p><strong>Effective Visibility:</strong> <?= $test_result['effective_visibility'] ?></p>
<p><strong>Status:</strong> <?= $test_result['trigger_status'] ?></p>

<?php if(!empty($test_result['time_details'])): ?>
<h4>Time Triggers:</h4>
<?php foreach($test_result['time_details'] as $d): ?>
<div class="trigger-details <?= $d['active']?'trigger-active':'trigger-inactive' ?>">
<p><strong><?= $d['day'] ?>:</strong> <?= $d['start'] ?> - <?= $d['end'] ?></p>
<p>Status: <?= $d['active']?'ACTIVE':'INACTIVE' ?> - <?= $d['reason'] ?></p>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if(!empty($test_result['calendar_details'])): ?>
<h4>Calendar Triggers:</h4>
<?php foreach($test_result['calendar_details'] as $d): ?>
<div class="trigger-details <?= $d['active']?'trigger-active':'trigger-inactive' ?>">
<p><strong><?= htmlspecialchars($d['title']) ?>:</strong> <?= $d['start'] ?> - <?= $d['end'] ?> (Mode: <?= $d['mode'] ?>)</p>
<p>Status: <?= $d['active']?'ACTIVE':'INACTIVE' ?> - <?= $d['reason'] ?></p>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
<?php endif; ?>

<table>
<tr>
<th>Template ID</th>
<th>Template Name</th>
<th>Description</th>
<th>Item ID</th>
<th>Entity</th>
<th>Visibility</th>
<th>Time Triggers</th>
<th>Calendar Triggers</th>
<th>Test</th>
</tr>

<?php foreach($items as $item):
$row_class = 'visibility-'.($item['visibility']??'private');
?>
<tr class="<?= $row_class ?>">
<td><?= $item['template_id'] ?? '-' ?></td>
<td><?= htmlspecialchars($item['template_name'] ?? '-') ?></td>
<td><?= htmlspecialchars($item['template_description'] ?? '-') ?></td>
<td><?= $item['item_id'] ?? '-' ?></td>
<td><?= htmlspecialchars($item['entity_id'] ?? '-') ?></td>
<td>
<form method="post">
<input type="hidden" name="template_id" value="<?= $item['template_id'] ?>">
<input type="hidden" name="form_type" value="item">
<select name="visibility" onchange="this.form.submit()">
<option value="public" <?= ($item['visibility']??'')==='public'?'selected':'' ?>>Public</option>
<option value="restricted" <?= ($item['visibility']??'')==='restricted'?'selected':'' ?>>Restricted</option>
<option value="private" <?= ($item['visibility']??'')==='private'?'selected':'' ?>>Private</option>
</select>
</form>
</td>

<td>
<?php foreach($item['time_triggers'] as $t): ?>
<div class="trigger-block">
<form method="post">
<input type="hidden" name="delete_id" value="<?= $t['id'] ?>">
<input type="hidden" name="trigger_type" value="time">
<input type="hidden" name="form_type" value="trigger_delete"> <strong><?= $t['day'] ?></strong>: <?= $t['start_time'] ?> - <?= $t['end_time'] ?>
<button type="submit" class="delete-btn">Delete</button>
</form>
</form>
</div>
<?php endforeach; ?>
<button onclick="addTimeTrigger(<?= $item['template_id'] ?>)" class="add-trigger-btn">Add Time Trigger</button>
<div id="time-trigger-form-<?= $item['template_id'] ?>" style="display:none;margin-top:10px;">
<form method="post" class="trigger-block">
<input type="hidden" name="template_id" value="<?= $item['template_id'] ?>">
<input type="hidden" name="form_type" value="time">
<label>Day:</label>
<select name="day" required>
<option value="Mon">Monday</option>
<option value="Tue">Tuesday</option>
<option value="Wed">Wednesday</option>
<option value="Thu">Thursday</option>
<option value="Fri">Friday</option>
<option value="Sat">Saturday</option>
<option value="Sun">Sunday</option>
</select>
<label>Start:</label><input type="time" name="start_time" required>
<label>End:</label><input type="time" name="end_time" required>
<button type="submit">Save</button>
<button type="button" onclick="document.getElementById('time-trigger-form-<?= $item['template_id'] ?>').style.display='none'">Cancel</button>
</form>
</div>
</td>

<td>
<?php foreach($item['calendar_triggers'] as $t): ?>
<div class="trigger-block">
<form method="post">
<input type="hidden" name="delete_id" value="<?= $t['id'] ?>">
<input type="hidden" name="trigger_type" value="calendar">
<input type="hidden" name="form_type" value="trigger_delete"> <strong><?= htmlspecialchars($t['title']) ?></strong><br><?= $t['start'] ?> to <?= $t['end'] ?><br>
Mode: <?= $t['mode'] ?>
<button type="submit" class="delete-btn">Delete</button>
</form>
</div>
<?php endforeach; ?>
<button onclick="addCalendarTrigger(<?= $item['template_id'] ?>)" class="add-trigger-btn">Add Calendar Trigger</button>
<div id="calendar-trigger-form-<?= $item['template_id'] ?>" style="display:none;margin-top:10px;">
<form method="post" class="trigger-block">
<input type="hidden" name="template_id" value="<?= $item['template_id'] ?>">
<input type="hidden" name="form_type" value="calendar">
<label>Event:</label>
<select name="calendar_event_id" required>
<?php foreach($calendar_events as $e): ?>
<option value="<?= $e['id'] ?>"><?= htmlspecialchars($e['title']) ?> (<?= $e['start'] ?> - <?= $e['end'] ?>) <?= $e['owner']==$user_id?'(Owned)':'' ?></option>
<?php endforeach; ?>
</select>
<label>Mode:</label>
<select name="mode">
<option value="ON">ON (Show during event)</option>
<option value="OFF">OFF (Hide during event)</option>
</select>
<button type="submit">Save</button>
<button type="button" onclick="document.getElementById('calendar-trigger-form-<?= $item['template_id'] ?>').style.display='none'">Cancel</button>
</form>
</div>
</td>

<td>
<form method="post">
<input type="hidden" name="template_id" value="<?= $item['template_id'] ?>">
<input type="hidden" name="form_type" value="test">
<button type="submit" class="test-btn">Test Visibility</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

<script>
function addTimeTrigger(id){
   document.getElementById('time-trigger-form-'+id).style.display='block';
}
function addCalendarTrigger(id){
   document.getElementById('calendar-trigger-form-'+id).style.display='block';
}
</script>

<h2>API Tokens</h2>
<?php if(isset($_SESSION['new_token'])): ?>
<div style="padding:10px;background:#d1ecf1;border:1px solid #bee5eb;margin-bottom:10px;">
<strong>Your new API token (copy now):</strong><br>
<code><?= htmlspecialchars($_SESSION['new_token']) ?></code>
</div>
<?php unset($_SESSION['new_token']); endif; ?>

<form method="post">
<input type="hidden" name="form_type" value="token">
<input type="hidden" name="action" value="create">
<button type="submit">Create New Token</button>
</form>

<table>
<tr><th>Token ID</th><th>Created At</th><th>Action</th></tr>
<?php foreach($tokens as $t): ?>
<tr>
<td><?= $t['id'] ?></td>
<td><?= $t['created_at'] ?></td>
<td>
<form method="post" style="display:inline">
<input type="hidden" name="form_type" value="token">
<input type="hidden" name="action" value="delete">
<input type="hidden" name="token_id" value="<?= $t['id'] ?>">
<button type="submit" class="delete-btn">Delete</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

</body>
</html>

