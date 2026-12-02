<?php
declare(strict_types=1);

function database(): PDO
{
    $bestand = getenv('GAMESPARK_DB') ?: dirname(__DIR__, 2) . '/private/gamespark-games.sqlite';
    $db = new PDO('sqlite:' . $bestand, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA busy_timeout = 3000');
    $db->exec('PRAGMA foreign_keys = ON');
    $schema = $db->query("SELECT name FROM sqlite_master WHERE name IN ('games', 'games_met_platformen', 'game_intros')")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('games', $schema, true)) {
        $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
    }
    if (!in_array('games_met_platformen', $schema, true)) {
        $db->exec(file_get_contents(__DIR__ . '/platformen.sql'));
    }
    if (!in_array('game_intros', $schema, true)) {
        $db->exec('CREATE TABLE IF NOT EXISTS game_intros (
            game_id INTEGER PRIMARY KEY REFERENCES games(id) ON DELETE CASCADE,
            intro TEXT NOT NULL,
            wikipedia_id INTEGER
        )');
    }
    return $db;
}
