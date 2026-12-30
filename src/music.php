<?php
require_once 'include.php';
checkRoles('aurum_connected');

// Adjust if your web server accesses the song folder via a different path/symlink
$SONG_DIR = '/home/sophia/songs';
$JOBS_FILE = $SONG_DIR . '/jobs.json';

// Treblo v3 endpoint (update if your deployment uses a different base URL)
$TREBLO_API_URL = 'https://api.treblo.ai/v3/songs/generate';

// Resolve current logged-in user ID
$current_user_id = null;
if (isset($user['id'])) {
    $current_user_id = (int)$user['id'];
} elseif (isset($_SESSION['user_id'])) {
    $current_user_id = (int)$_SESSION['user_id'];
} elseif (isset($_SESSION['user']['id'])) {
    $current_user_id = (int)$_SESSION['user']['id'];
}

if (!$current_user_id) {
    http_response_code(403);
    die('Unable to determine logged-in user ID.');
}

// Fetch user's Discord ID (if available) to match jobs queued via Discord/MCP
$user_row = $db->query("SELECT discord_id, name FROM users WHERE id = ?", $current_user_id)->fetchArray();
$current_discord_id = (string)($user_row['discord_id'] ?? '');
$current_username = (string)($user_row['name'] ?? 'user');

// Fetch user's saved Treblo auth config
$auth = $db->query(
    "SELECT api_key, output_format, default_instrumental
     FROM user_song_auths
     WHERE user_id = ? AND provider = 'treblo'",
    $current_user_id
)->fetchArray();
$has_auth = !empty($auth['api_key']);

function load_jobs($path) {
    if (!is_file($path)) return [];
    $raw = file_get_contents($path);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function save_jobs($path, $jobs) {
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }
    file_put_contents($path, json_encode($jobs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function is_user_job($job, $user_id, $discord_id) {
    if (isset($job['user_id']) && (string)$job['user_id'] === (string)$user_id) return true;
    if ($discord_id !== '' && isset($job['discord_id']) && (string)$job['discord_id'] === $discord_id) return true;
    return false;
}

function safe_song_path($song_dir, $file_path) {
    if (!$file_path) return null;
    $base = basename($file_path);
    $candidate = $song_dir . '/' . $base;
    if (is_file($candidate)) return $candidate;
    $real_dir = realpath($song_dir);
    $real_file = realpath($file_path);
    if ($real_dir && $real_file && strpos($real_file, $real_dir . DIRECTORY_SEPARATOR) === 0 && is_file($real_file)) {
        return $real_file;
    }
    return null;
}

function http_post_json($url, $api_key, array $payload, $timeout = 120) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $api_key,
            'Content-Type: application/json',
            'Accept: application/json, audio/*',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $content_type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    if ($body === false) {
        return [false, $status, $content_type, null, 'cURL error: ' . $err];
    }
    return [true, $status, $content_type, $body, ''];
}

function download_audio_to_file($url, $api_key, $dest_path, $timeout = 120) {
    $fp = fopen($dest_path, 'wb');
    if (!$fp) {
        return [false, 'Unable to open destination file for writing.'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $api_key,
            'Accept: audio/*, */*',
        ],
    ]);
    $ok = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);

    if (!$ok || $status < 200 || $status >= 300 || !is_file($dest_path) || filesize($dest_path) === 0) {
        @unlink($dest_path);
        return [false, $err !== '' ? $err : "Audio download failed (HTTP {$status})."];
    }
    return [true, ''];
}

function treblo_generate_song($api_url, $api_key, $song_dir, $job_id, array $spec) {
    $payload = [
        'title' => $spec['title'],
        'style' => $spec['style'],
        'prompt' => $spec['prompt'],
        'lyrics' => $spec['lyrics'],
        'format' => $spec['format'],
        'instrumental' => (bool)$spec['instrumental'],
    ];

    [$ok, $status, $content_type, $body, $err] = http_post_json($api_url, $api_key, $payload);
    if (!$ok) {
        return ['status' => 'failed', 'error' => $err, 'file_path' => ''];
    }
    if ($status < 200 || $status >= 300) {
        $snippet = substr((string)$body, 0, 300);
        return ['status' => 'failed', 'error' => "Treblo HTTP {$status}: {$snippet}", 'file_path' => ''];
    }

    $ext = preg_replace('/[^a-z0-9]/', '', strtolower($spec['format'] ?: 'mp3')) ?: 'mp3';
    $out_path = $song_dir . '/' . $job_id . '.' . $ext;

    // Direct binary audio response
    if (stripos($content_type, 'audio/') === 0) {
        if (file_put_contents($out_path, $body) === false) {
            return ['status' => 'failed', 'error' => 'Failed to save audio file.', 'file_path' => ''];
        }
        return ['status' => 'done', 'error' => '', 'file_path' => $out_path];
    }

    $json = json_decode($body, true);
    if (!is_array($json)) {
        return ['status' => 'failed', 'error' => 'Unexpected response format from Treblo.', 'file_path' => ''];
    }

    // Base64 audio field (if returned inline)
    foreach (['audio_base64', 'audio', 'data'] as $b64_key) {
        if (!empty($json[$b64_key]) && is_string($json[$b64_key]) && strlen($json[$b64_key]) > 256) {
            $decoded = base64_decode($json[$b64_key], true);
            if ($decoded !== false) {
                file_put_contents($out_path, $decoded);
                return ['status' => 'done', 'error' => '', 'file_path' => $out_path];
            }
        }
    }

    // Audio URL to download
    $audio_url = $json['audio_url']
        ?? $json['url']
        ?? $json['download_url']
        ?? ($json['data']['audio_url'] ?? '')
        ?? ($json['data']['url'] ?? '');

    if ($audio_url !== '') {
        [$dl_ok, $dl_err] = download_audio_to_file($audio_url, $api_key, $out_path);
        if (!$dl_ok) {
            return ['status' => 'failed', 'error' => $dl_err, 'file_path' => ''];
        }
        return ['status' => 'done', 'error' => '', 'file_path' => $out_path];
    }

    // Async provider job ID returned (left pending for your worker to finish)
    $remote_id = $json['job_id'] ?? $json['id'] ?? ($json['data']['id'] ?? '');
    if ($remote_id !== '') {
        return [
            'status' => 'pending',
            'remote_job_id' => (string)$remote_id,
            'error' => '',
            'file_path' => '',
        ];
    }

    return ['status' => 'failed', 'error' => 'Treblo response had no audio URL or job ID.', 'file_path' => ''];
}

// --- Stream / Download endpoint ---
if (isset($_GET['action']) && in_array($_GET['action'], ['stream', 'download'], true) && isset($_GET['id'])) {
    $job_id = (string)$_GET['id'];
    $jobs = load_jobs($JOBS_FILE);

    if (!isset($jobs[$job_id]) || !is_user_job($jobs[$job_id], $current_user_id, $current_discord_id)) {
        http_response_code(404);
        die('Song not found.');
    }

    $real_path = safe_song_path($SONG_DIR, $jobs[$job_id]['file_path'] ?? '');
    if (!$real_path) {
        http_response_code(404);
        die('Audio file not found on disk.');
    }

    $ext = strtolower(pathinfo($real_path, PATHINFO_EXTENSION));
    $mime_map = [
        'mp3' => 'audio/mpeg',
        'ogg' => 'audio/ogg',
        'wav' => 'audio/wav',
        'flac' => 'audio/flac',
        'm4a' => 'audio/mp4',
    ];
    $mime = $mime_map[$ext] ?? 'application/octet-stream';
    $download_name = preg_replace('/[^a-zA-Z0-9._-]+/', '_', ($jobs[$job_id]['title'] ?? $job_id)) . '.' . $ext;

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($real_path));
    header('Accept-Ranges: bytes');
    if ($_GET['action'] === 'download') {
        header('Content-Disposition: attachment; filename="' . $download_name . '"');
    } else {
        header('Content-Disposition: inline; filename="' . $download_name . '"');
    }
    readfile($real_path);
    exit;
}

// --- AJAX Handlers ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    if (isset($_POST['generate_song'])) {
        if (!$has_auth) {
            echo json_encode(['success' => false, 'error' => 'Please configure your Treblo API key in treblo_auth.php first.']);
            exit;
        }

        $title = trim($_POST['title'] ?? '');
        $prompt = trim($_POST['prompt'] ?? '');
        $lyrics = trim($_POST['lyrics'] ?? '');
        $style = trim($_POST['style'] ?? '');
        $format = in_array($_POST['output_format'] ?? '', ['mp3', 'ogg', 'wav', 'flac', 'm4a'], true)
            ? $_POST['output_format']
            : ($auth['output_format'] ?? 'mp3');
        $instrumental = isset($_POST['instrumental']);

        if ($prompt === '' && $lyrics === '') {
            echo json_encode(['success' => false, 'error' => 'Provide a prompt or lyrics.']);
            exit;
        }

        $job_id = 'web_' . bin2hex(random_bytes(6));
        if ($title === '') {
            $title = $style !== '' ? $style : 'Untitled Track';
        }

        $spec = [
            'title' => $title,
            'style' => $style,
            'prompt' => $prompt,
            'lyrics' => $lyrics,
            'format' => $format,
            'instrumental' => $instrumental,
        ];

        $jobs = load_jobs($JOBS_FILE);
        $jobs[$job_id] = array_merge([
            'id' => $job_id,
            'user_id' => $current_user_id,
            'discord_id' => $current_discord_id,
            'user' => $current_username,
            'status' => 'pending',
            'source' => 'web',
            'created_at' => date('Y-m-d H:i:s'),
            'file_path' => '',
            'error' => '',
        ], $spec);
        save_jobs($JOBS_FILE, $jobs);

        $result = treblo_generate_song($TREBLO_API_URL, decrypt_data($auth['api_key']), $SONG_DIR, $job_id, $spec);

        $jobs = load_jobs($JOBS_FILE);
        if (isset($jobs[$job_id])) {
            $jobs[$job_id]['status'] = $result['status'];
            $jobs[$job_id]['file_path'] = $result['file_path'] ?? '';
            $jobs[$job_id]['error'] = $result['error'] ?? '';
            if (!empty($result['remote_job_id'])) {
                $jobs[$job_id]['remote_job_id'] = $result['remote_job_id'];
            }
            save_jobs($JOBS_FILE, $jobs);
        }

        if ($result['status'] === 'failed') {
            echo json_encode(['success' => false, 'job_id' => $job_id, 'error' => $result['error']]);
            exit;
        }

        $msg = $result['status'] === 'done'
            ? 'Song generated and saved to your library!'
            : 'Song accepted by Treblo (pending completion).';

        echo json_encode(['success' => true, 'job_id' => $job_id, 'message' => $msg]);
        exit;
    }

    if (isset($_POST['delete_song'])) {
        $job_id = trim($_POST['job_id'] ?? '');
        $jobs = load_jobs($JOBS_FILE);

        if (!isset($jobs[$job_id]) || !is_user_job($jobs[$job_id], $current_user_id, $current_discord_id)) {
            echo json_encode(['success' => false, 'error' => 'Song not found or permission denied.']);
            exit;
        }

        $real_path = safe_song_path($SONG_DIR, $jobs[$job_id]['file_path'] ?? '');
        if ($real_path && is_file($real_path)) {
            @unlink($real_path);
        }

        unset($jobs[$job_id]);
        save_jobs($JOBS_FILE, $jobs);

        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Unknown action.']);
    exit;
}

// --- Load all songs belonging to this user ---
$all_jobs = load_jobs($JOBS_FILE);
$my_songs = [];
foreach ($all_jobs as $jid => $job) {
    if (is_user_job($job, $current_user_id, $current_discord_id)) {
        $job['_id'] = $jid;
        $my_songs[] = $job;
    }
}
usort($my_songs, function ($a, $b) {
    return strcmp($b['created_at'] ?? '', $a['created_at'] ?? '');
});
?>

<h1>Aurum Music Studio</h1>
<p>
    Generate new tracks using your personal Treblo key, listen, download, or delete your songs.
    (<a href="treblo_auth.php">Configure Treblo API Key</a>)
</p>

<?php if (!$has_auth): ?>
    <div style="border:1px solid #d9534f; background:#fdf2f2; padding:12px; margin-bottom:20px; max-width:720px;">
        <strong>No Treblo API key configured.</strong>
        <a href="treblo_auth.php">Add your key here</a> before generating songs.
    </div>
<?php endif; ?>

<div style="border:1px solid #ccc; padding:15px; max-width:720px; margin-bottom:25px;">
    <h2 style="margin-top:0;">Generate a Song</h2>
    <form id="gen_song_form">
        <div style="margin-bottom:10px;">
            <label for="title"><strong>Title:</strong></label><br>
            <input type="text" id="title" name="title" style="width:100%;" placeholder="My Track Title">
        </div>

        <div style="margin-bottom:10px;">
            <label for="style"><strong>Style / Genre:</strong></label><br>
            <input type="text" id="style" name="style" style="width:100%;" placeholder="e.g. ska-punk, darkwave, jazz-noir, progressive house">
        </div>

        <div style="margin-bottom:10px;">
            <label for="prompt"><strong>Prompt / Description:</strong></label><br>
            <textarea id="prompt" name="prompt" rows="3" style="width:100%;" placeholder="Describe the mood, instruments, tempo..."></textarea>
        </div>

        <div style="margin-bottom:10px;">
            <label for="lyrics"><strong>Lyrics (optional):</strong></label><br>
            <textarea id="lyrics" name="lyrics" rows="5" style="width:100%;" placeholder="[Verse 1]..."></textarea>
        </div>

        <div style="margin-bottom:12px;">
            <label for="output_format"><strong>Format:</strong></label>
            <select id="output_format" name="output_format">
                <?php
                $cur_fmt = $auth['output_format'] ?? 'mp3';
                foreach (['mp3', 'ogg', 'wav', 'flac', 'm4a'] as $fmt):
                ?>
                    <option value="<?= $fmt ?>" <?= $cur_fmt === $fmt ? 'selected' : '' ?>><?= strtoupper($fmt) ?></option>
                <?php endforeach; ?>
            </select>

            <label style="margin-left:20px;">
                <input type="checkbox" name="instrumental" <?= !empty($auth['default_instrumental']) ? 'checked' : '' ?>>
                Instrumental (no vocals)
            </label>
        </div>

        <button type="submit" id="gen_btn" <?= !$has_auth ? 'disabled' : '' ?>>Generate Song</button>
    </form>
    <div id="gen_result" style="margin-top:10px;"></div>
</div>

<h2>Your Songs (<?= count($my_songs) ?>)</h2>

<?php if (empty($my_songs)): ?>
    <p style="color:#666;">No songs yet. Generate one above or ask <code>@aurum</code> in Discord.</p>
<?php else: ?>
    <table border="1" cellpadding="8" cellspacing="0" style="border-collapse:collapse; width:100%; max-width:960px;">
        <thead>
            <tr style="background:#f5f5f5;">
                <th>Title</th>
                <th>Style</th>
                <th>Status</th>
                <th>Created</th>
                <th>Player</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($my_songs as $s):
                $jid = $s['_id'];
                $status = $s['status'] ?? 'pending';
                $has_file = ($status === 'done') && safe_song_path($SONG_DIR, $s['file_path'] ?? '') !== null;
            ?>
                <tr id="row-<?= htmlspecialchars($jid) ?>">
                    <td>
                        <strong><?= htmlspecialchars($s['title'] ?? 'Untitled') ?></strong><br>
                        <small style="color:#666;"><code><?= htmlspecialchars($jid) ?></code></small>
                    </td>
                    <td><?= htmlspecialchars($s['style'] ?? '') ?></td>
                    <td>
                        <?php if ($status === 'done'): ?>
                            <span style="color:green;">✅ Done</span>
                        <?php elseif ($status === 'pending'): ?>
                            <span style="color:#b8860b;">⏳ Pending</span>
                        <?php else: ?>
                            <span style="color:red;" title="<?= htmlspecialchars($s['error'] ?? '') ?>">❌ Failed</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($s['created_at'] ?? '') ?></td>
                    <td>
                        <?php if ($has_file): ?>
                            <audio controls preload="none" style="height:34px; width:240px;">
                                <source src="?action=stream&id=<?= urlencode($jid) ?>">
                            </audio>
                        <?php else: ?>
                            <span style="color:#888;">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($has_file): ?>
                            <a href="?action=download&id=<?= urlencode($jid) ?>">Download</a> |
                        <?php endif; ?>
                        <a href="#" class="delete-song" data-id="<?= htmlspecialchars($jid) ?>" style="color:#c00;">Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(function(){
    $('#gen_song_form').submit(function(e){
        e.preventDefault();
        $('#gen_btn').prop('disabled', true);
        $('#gen_result').html('<p>Generating song via Treblo (this can take a minute)...</p>');
        $.post('', $(this).serialize() + '&generate_song=1', function(resp){
            if (resp.success) {
                $('#gen_result').html('<p style="color:green">✅ ' + (resp.message || 'Done!') + ' Reloading...</p>');
                setTimeout(() => location.reload(), 900);
            } else {
                $('#gen_btn').prop('disabled', false);
                $('#gen_result').html('<p style="color:red">❌ ' + (resp.error || 'Generation failed') + '</p>');
            }
        }, 'json').fail(function(xhr, status, err){
            $('#gen_btn').prop('disabled', false);
            $('#gen_result').html('<p style="color:red">❌ Request failed: ' + err + '</p>');
        });
    });

    $('.delete-song').click(function(e){
        e.preventDefault();
        const id = $(this).data('id');
        if (!confirm('Delete this song and its audio file permanently?')) return;
        $.post('', { delete_song: 1, job_id: id }, function(resp){
            if (resp.success) {
                $('#row-' + id).fadeOut(200, function(){ $(this).remove(); });
            } else {
                alert('❌ ' + (resp.error || 'Failed to delete song'));
            }
        }, 'json');
    });
});
</script>
