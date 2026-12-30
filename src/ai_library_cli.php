#!/usr/bin/env php
<?php
// Ensure this script can only be run from the CLI
if (PHP_SAPI !== 'cli') {
    die("This script can only be run from the command line.\n");
}

require_once __DIR__ . '/include.php';
require_once __DIR__ . '/ai_library.php';

$ai = new ai_library($db);

// Parse CLI options
$options = getopt('', ['name:', 'base64']); // require value for --name
$base64 = isset($options['base64']);
$name = $options['name'] ?? null;

// Fallback to first positional argument if --name not given
if (!$name) {
    $argvCopy = $argv;
    array_shift($argvCopy); // remove script name
    foreach ($argvCopy as $arg) {
        if (!str_starts_with($arg, '-')) {
            $name = $arg;
            break;
        }
    }
}

if ($name) {
    // Fetch specific item by name (case-insensitive)
    $item = $ai->get($name);
    if ($item === null) {
        fwrite(STDERR, "Item '{$name}' not found.\n");
        exit(1);
    }
    $text = $item['content'] ?? '';
} else {
    // List all items without triggering HTML fetch
    $items = $ai->listAll();
    if (empty($items)) {
        $text = "No items found in AI Library.\n";
    } else {
        $lines = ["Name"];
        foreach ($items as $item) {
            $lines[] = $item['name'] ?? '(no name)';
        }
        $text = implode("\n", $lines);
    }
}

// Output text (optionally base64-encoded)
if ($base64 && $text) {
    echo base64_encode($text) . "\n";
} else {
    echo $text . "\n";
}
