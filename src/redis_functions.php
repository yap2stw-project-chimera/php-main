<?php
// redis_functions.php

/**
 * Maakt een verbinding met de Redis-server en authenticeert.
 * @return Redis | false De Redis-object instantie of false bij fout.
 */
function connectRedis() {
    global $redis_password;
    try {
        $redis = new Redis();
        $redis->connect('127.0.0.1', 6379);

        // Vervang 'jouw_super_geheime_wachtwoord' met het daadwerkelijke wachtwoord.
        // Een betere aanpak is om dit wachtwoord uit een omgevingsvariabele te laden.
        $redis->auth($redis_password);

        return $redis;
    } catch (Exception $e) {
        // Log de fout, maar toon deze niet aan de gebruiker voor veiligheid.
        error_log("Fout bij verbinden met Redis: " . $e->getMessage());
        return false;
    }
}

/**
 * Slaat een wachtwoord op in Redis voor een specifieke gebruiker en machine.
 * @param int $user_id ID van de gebruiker.
 * @param int $machine_id ID van de machine.
 * @param string $password Het wachtwoord om op te slaan.
 * @return bool True bij succes, false bij fout.
 */
function savePasswordInRedis($user_id, $machine_id, $password) {
    $redis = connectRedis();
    if (!$redis) {
        return false;
    }

    $unique_key = "pass:{$user_id}:{$machine_id}";
    $expires_in_seconds = 15 * 60; // 15 minuten

    // setex retourneert true bij succes, false bij fout.
    return $redis->setex($unique_key, $expires_in_seconds, $password);
}

/**
 * Haalt een wachtwoord op uit Redis.
 * @param int $user_id ID van de gebruiker.
 * @param int $machine_id ID van de machine.
 * @return string | false Het wachtwoord of false als het niet bestaat.
 */
function getPasswordFromRedis($user_id, $machine_id) {
    $redis = connectRedis();
    if (!$redis) {
        return false;
    }

    $unique_key = "pass:{$user_id}:{$machine_id}";
    $password = $redis->get($unique_key);

    return $password;
}

/**
 * Verwijdert een wachtwoord uit Redis.
 * @param int $user_id ID van de gebruiker.
 * @param int $machine_id ID van de machine.
 * @return int Het aantal verwijderde keys. 1 bij succes, 0 bij geen key gevonden.
 */
function removePasswordFromRedis($user_id, $machine_id) {
    $redis = connectRedis();
    if (!$redis) {
        return 0;
    }

    $unique_key = "pass:{$user_id}:{$machine_id}";
    return $redis->del($unique_key);
}

/**
 * Controleert of er een wachtwoord in Redis is opgeslagen voor een machine.
 * @param int $user_id ID van de gebruiker.
 * @param int $machine_id ID van de machine.
 * @return bool True als de key bestaat, anders false.
 */
function checkPasswordInRedis($user_id, $machine_id) {
    $redis = connectRedis();
    if (!$redis) {
        return false;
    }

    $unique_key = "pass:{$user_id}:{$machine_id}";
    return $redis->exists($unique_key);
}
