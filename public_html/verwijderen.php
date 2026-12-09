<?php
require __DIR__ . '/../app/games.php';
require __DIR__ . '/../app/database.php';
require __DIR__ . '/../app/formulier-sessie.php';

$id = filter_var(tekst($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$game = false;
$melding = 'Deze game is niet gevonden.';

try {
    if ($id !== false) {
        $db = database();
        $query = $db->prepare('SELECT title, release_year FROM games WHERE id = ?');
        $query->execute([$id]);
        $game = $query->fetch();
        $query->closeCursor();

        if ($game && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $query = $db->prepare('DELETE FROM games WHERE id = ?');
            $query->execute([$id]);
            if ($query->rowCount() > 0) {
                header('Location: overzicht.php', true, 303);
                exit;
            }
            $game = false;
        }
    }
    if (!$game) {
        http_response_code(404);
    }
} catch (PDOException $uitzondering) {
    error_log($uitzondering->getMessage());
    http_response_code(503);
    $melding = 'Verwijderen lukt nu niet. Probeer het later opnieuw.';
}

$pagina = 'Game verwijderen';
require __DIR__ . '/../app/header.php';
?>
<main class="container">
    <h1>Game verwijderen</h1>
    <?php if (!$game || http_response_code() === 503): ?>
    <p class="melding"><?= escape($melding) ?></p>
    <a class="terug" href="overzicht.php">Terug naar overzicht</a>
    <?php else: ?>
    <p class="melding">Wil je <strong><?= escape($game['title']) ?></strong> (<?= escape($game['release_year']) ?>) verwijderen?</p>
    <form method="post" class="formulier-knoppen">
        <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
        <a class="knop" href="game.php?id=<?= $id ?>">Annuleren</a>
        <button class="knop knop-verwijderen">Game verwijderen</button>
    </form>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../app/footer.php'; ?>
