BEGIN IMMEDIATE;
CREATE TABLE IF NOT EXISTS game_platforms (
    game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
    platform TEXT NOT NULL,
    PRIMARY KEY (game_id, platform)
);
CREATE INDEX IF NOT EXISTS game_platforms_filter ON game_platforms (platform, game_id);
INSERT OR IGNORE INTO game_platforms (game_id, platform)
SELECT id, platform FROM games WHERE platform <> '';
CREATE TRIGGER IF NOT EXISTS game_platforms_insert AFTER INSERT ON games
WHEN NEW.platform <> ''
BEGIN
    INSERT INTO game_platforms (game_id, platform) VALUES (NEW.id, NEW.platform);
END;
CREATE VIEW IF NOT EXISTS games_met_platformen AS
SELECT games.*, (
    SELECT group_concat(platform, '|') FROM game_platforms WHERE game_id = games.id
) AS platformen
FROM games;
COMMIT;
