<?php
class ai_library {

    protected $db;
    protected $html2txt_bin = '/home/heppy/bin/html2txt';
    protected $wiki2txt_bin = '/home/heppy/bin/wiki2txt';
    protected $blog2txt_bin = '/home/heppy/bin/blog2txt';
    protected $file_base_path = '/home/yap2stw/llm/libary/';
    protected $cache_ttl = 900; // 15 minutes

    public function __construct($db) {
        $this->db = $db;
    }

    // Add a new item
    public function add($name, $description, $source_type, $source_path = null) {
        $this->db->query(
            "INSERT INTO ai_library (name, description, source_type, source_path) VALUES (?, ?, ?, ?)",
            $name, $description, $source_type, $source_path
        );
        return $this->db->lastInsertID();
    }

    // Update existing item
    public function update($name, $description, $source_type, $source_path = null) {
        $this->db->query(
            "UPDATE ai_library SET description=?, source_type=?, source_path=? WHERE name=?",
            $description, $source_type, $source_path, $name
        );
        return $this->db->affectedRows();
    }

    // Remove item
    public function remove($name) {
        $this->db->query("DELETE FROM ai_library WHERE name=?", $name);
        return $this->db->affectedRows();
    }

    public function refresh($item) {
        switch ($item['source_type']) {
            case 'http':
                return $this->fetchCached($item, $this->html2txt_bin);
            case 'wiki':
                return $this->fetchCached($item, $this->wiki2txt_bin);
            case 'blog':
                return $this->fetchCached($item, $this->blog2txt_bin);
            default:
                return null;
        }
    }

    // Fetch item
    public function get($name) {
        $item = $this->db->query(
            "SELECT * FROM ai_library WHERE LOWER(name)=LOWER(?)",
            $name
        )->fetchArray();

        if (!$item) return null;

        $result = [
            'content' => null
        ];

        switch ($item['source_type']) {
            case 'http':
                $result['content'] = $this->fetchCached($item, $this->html2txt_bin);
                break;
            case 'wiki':
                $result['content'] = $this->fetchCached($item, $this->wiki2txt_bin);
                break;
            case 'blog':
                $result['content'] = $this->fetchCached($item, $this->blog2txt_bin);
                break;
            case 'file':
                $path = realpath($this->file_base_path . $item['source_path']);
                if ($path && str_starts_with($path, $this->file_base_path)) {
                    $result['content'] = file_get_contents($path);
                    $result['source_url'] = $path;
                }
                break;
            case 'fixed':
                $result['content'] = $item['source_path'];
                break;
        }

        return $result;
    }

    protected function fetchCached($item, $bin) {
        $now = time();
        if (!empty($item['cache']) && strtotime($item['cache_time']) + $this->cache_ttl > $now) {
            return $item['cache'];
        }
        $text = $this->fetchHtmlText($bin, $item['source_path']);
        $this->db->query("UPDATE ai_library SET cache=?, cache_time=NOW() WHERE id=?", $text, $item['id']);
        return $text;
    }

    protected function fetchHtmlText($bin, $url) {
        $cmd = escapeshellcmd($bin) . ' ' . escapeshellarg($url);
        return shell_exec($cmd);
    }

    // Drop cache manually
    public function dropCache($name) {
        $this->db->query("UPDATE ai_library SET cache=NULL, cache_time=NULL WHERE name=?", $name);
        return $this->db->affectedRows();
    }

    // List all items
    public function listAll() {
        return $this->db->query("SELECT * FROM ai_library")->fetchAll();
    }
}
