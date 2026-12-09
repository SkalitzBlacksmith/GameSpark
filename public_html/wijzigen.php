<?php
require __DIR__ . '/../app/games.php';
require __DIR__ . '/../app/database.php';

$id = filter_var(tekst($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$game = false;
if ($id !== false) {
    try {
        $query = database()->prepare('SELECT games_met_platformen.*, intro, wikipedia_id FROM games_met_platformen LEFT JOIN game_intros ON game_id = id WHERE id = ?');
        $query->execute([$id]);
        $game = $query->fetch();
    } catch (PDOException $fout) {
        error_log($fout->getMessage());
        http_response_code(503);
    }
}
if (!$game) {
    http_response_code(404);
}

$pagina = 'Game aanpassen';
require __DIR__ . '/../app/header.php';
?>
<main class="container">
    <?php if (!$game): ?>
    <div class="pagina-kop"><h1>Deze game is niet gevonden.</h1></div>
    <a class="terug" href="overzicht.php">← Overzicht</a>
    <?php else: ?>
    <div class="pagina-kop"><h1>Game aanpassen</h1></div>
    <p><?= escape($game['title']) ?></p>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../app/footer.php'; ?>
