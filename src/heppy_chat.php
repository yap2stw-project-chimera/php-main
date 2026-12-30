<?php
require_once 'include.php';

checkRoles('aurum_connected'); 

// --- CLI and HA configuration ---
$assist_cli = '/home/yap2stw/llm/cmdline-assist/assist.py';
$ha_env = '/home/yap2stw/llm/cmdline-assist/.env';

if (!isset($_SESSION['ci'])) {
    $_SESSION['ci'] = bin2hex(random_bytes(16)); // 32-char random ID
}

// --- API Proxy: Handle AJAX chat messages ---
if (isset($_GET['action']) && $_GET['action'] === 'send') {
    header('Content-Type: application/json; charset=utf-8');

    $input = json_decode(file_get_contents('php://input'), true);
    $text = trim($input['text'] ?? '');

    if (!$text) {
        echo json_encode(['text' => '']);
        exit;
    }

    // Get token
    $token = ai_auth_string();

    $static_pipeline_id = "01k1xkb79tn65p42k045a6ph5g";
    if (function_exists('get_user_selected_agent')) {
        $pipeline_id = get_user_selected_agent($_SESSION['user_id']);
        if (empty($pipeline_id)) $pipeline_id = $static_pipeline_id;
    } else {
        $pipeline_id = $static_pipeline_id;
    }
    $username = get_username($_SESSION['user_id']);
    $python = 'python3';
    $cmd_parts = [
        escapeshellcmd($python),
        escapeshellarg($assist_cli),
        '--cli',
        '--agent', escapeshellarg($pipeline_id),
        '--env', escapeshellarg($ha_env),
        '--conversationid', escapeshellarg($_SESSION['ci']),
        escapeshellarg("auth_string $token user $username asks @heppy $text")
   

 ];

    $cmd = implode(' ', $cmd_parts);

    $output = [];
    $return_var = 0;
    exec($cmd , $output, $return_var);
    ai_delete_auth_string($token);

    $bot_text = strip_tags(preg_replace('/\e\[[0-9;]*m/', '', implode("\n", $output)));
    if (!$bot_text) {
        $bot_text = 'No response from assistant.';
    }

    echo json_encode(['text' => $bot_text]);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Heppy Bot Web Client</title>
<style>
body { 
    font-family: sans-serif; 
    max-width: 700px; 
    margin: auto; 
    padding: 1em; 
    background: #f6f6f6; 
}
#chat { 
    border: 1px solid #ccc; 
    border-radius: 8px; 
    padding: 1em; 
    height: 60vh;
    overflow-y: auto; 
    background: #fff; 
    margin-bottom: 1em; 
}
.msg { 
    margin: 0.5em 0; 
    padding: 0.5em 0.75em; 
    border-radius: 12px; 
    max-width: 75%; 
    clear: both; 
    word-wrap: break-word; 
}
.user { background: #d0ebff; float: right; text-align: right; }
.bot { background: #d3f9d8; float: left; text-align: left; }
.system { background: #f0f0f0; text-align: center; clear: both; }
pre, code { background: #eee; padding: 2px 4px; border-radius: 4px; }
pre { padding: 6px; overflow-x: auto; }
input, button, select { 
    margin-top: 0.5em; 
    padding: 0.5em; 
    font-size: 1em; 
}
input#text { width: 100%; box-sizing: border-box; }
button, select { width: auto; }
@media (max-width: 480px) {
    #chat { height: 50vh; }
    .msg { max-width: 90%; }
}
</style>
</head>
<body>
<h1>Heppy Bot</h1>
<div id="chat"></div>
<input id="text" placeholder="Type your query" style="width:70%" onkeydown="checkEnter(event)">
<button onclick="sendMsg()">Send</button>
<button id="speakBtn" onmousedown="startSTT()" onmouseup="stopSTT()">🎤 Hold to Speak</button>
<label><input type="checkbox" id="ttsCheckbox"> Enable TTS</label>
<label>Language: <select id="langSelect">
  <option value="en-US">English (US)</option>
  <option value="en-GB">English (UK)</option>
  <option value="nl-NL">Dutch</option>
  <option value="de-DE">German</option>
  <option value="fr-FR">French</option>
  <option value="es-ES">Spanish</option>
  <option value="ar-SA">Arabic</option>
</select></label>

<script>
function checkEnter(e){
    if(e.key === "Enter"){
        e.preventDefault();
        sendMsg();
    }
}

let recognition;

function formatBotText(text) {
    // Escape HTML first
    text = text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");

    // Code blocks ```...```
    text = text.replace(/```([\s\S]*?)```/g, '<pre><code>$1</code></pre>');

    // Links (http/https)
    text = text.replace(/(https?:\/\/[^\s<`]+)/g, function(match) {
        const cleanUrl = match.replace(/[\]\)\}>.,;:!?]+$/, '');
        return '<a href="' + cleanUrl + '" target="_blank">' + cleanUrl + '</a>';
    });

    // Links (www. → prepend https://)
    text = text.replace(/(^|[^\/])(www\.[^\s<`]+)/g, function(_, prefix, url) {
        const cleanUrl = url.replace(/[\]\)\}>.,;:!?]+$/, '');
        return prefix + '<a href="https://' + cleanUrl + '" target="_blank">' + cleanUrl + '</a>';
    });

    // Inline code `...` but skip if it looks like a URL
    text = text.replace(/`(?!https?:\/\/|www\.)([^`]+)`/g, '<code>$1</code>');

    // Bold **...**
    text = text.replace(/\*\*(.*?)\*\*/g, '<b>$1</b>');

    // Italic *...*
    text = text.replace(/\*(.*?)\*/g, '<i>$1</i>');

    // Headings
    text = text.replace(/^### (.*)$/gm, '<h3>$1</h3>');
    text = text.replace(/^## (.*)$/gm, '<h2>$1</h2>');
    text = text.replace(/^# (.*)$/gm, '<h1>$1</h1>');

    // Lists
    text = text.replace(/^\s*[-*•] (.*)$/gm, '• $1');

    // Newlines → <br>
    text = text.replace(/\n/g, '<br>');

    return text;
}


// --- Chat Display ---
function addMsg(text, cls="system"){
    const div = document.createElement('div');
    div.className = 'msg ' + cls;
    if(cls === 'bot'){
        div.innerHTML = formatBotText(text);
    } else {
        div.textContent = text;
    }
    document.getElementById('chat').appendChild(div);
    document.getElementById('chat').scrollTop = document.getElementById('chat').scrollHeight;
}

// --- Send to PHP ---
function sendMsg(){
    const t = document.getElementById('text').value.trim();
    if(!t) return;
    addMsg(t,'user');
    document.getElementById('text').value = '';

    fetch('?action=send',{
        method:'POST',
        body: JSON.stringify({text: t})
    })
    .then(r => r.json())
    .then(d => {
        addMsg(d.text,'bot');
        if(document.getElementById('ttsCheckbox').checked){
            speakTTS(d.text);
        }
    })
    .catch(e => addMsg('❌ Error: '+e,'system'));
}

// --- TTS ---
function speakTTS(text){
    if(!("speechSynthesis" in window)) return;
    const utter = new SpeechSynthesisUtterance(text);
    utter.lang = document.getElementById('langSelect').value;
    speechSynthesis.speak(utter);
}

// --- STT ---
function initSTT(){
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if(!SpeechRecognition){
        addMsg("⚠ STT not supported", "system");
        return null;
    }
    recognition = new SpeechRecognition();
    recognition.lang = document.getElementById('langSelect').value;
    recognition.interimResults = false;
    recognition.maxAlternatives = 1;
    recognition.onstart = () => addMsg("🎙 Listening...", "system");
    recognition.onerror = e => addMsg("❌ STT error: "+e.error,"system");
    recognition.onresult = event => {
        const transcript = event.results[0][0].transcript;
        document.getElementById('text').value = transcript;
        sendMsg();
    };
    return recognition;
}

function startSTT(){
    if(!recognition) recognition = initSTT();
    if(!recognition) return;
    recognition.lang = document.getElementById('langSelect').value;
    recognition.start();
}
function stopSTT(){
    if(recognition) recognition.stop();
}
</script>
</body>
</html>
