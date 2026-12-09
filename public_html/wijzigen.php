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

$velden = [
    'naam' => '', 'releasejaar' => '', 'genre' => '',
    'afbeelding_url' => '', 'status' => '', 'rating' => '', 'aangeraden_door' => '', 'notitie' => '', 'intro' => '', 'wikipedia_id' => '',
];
$fouten = [];
$platformen = [];

if ($game) {
    $velden = [
        'naam' => (string) $game['title'],
        'releasejaar' => (string) $game['release_year'],
        'genre' => (string) $game['genre'],
        'afbeelding_url' => (string) $game['image_url'],
        'status' => (string) $game['status'],
        'rating' => (string) ($game['rating'] ?? ''),
        'aangeraden_door' => (string) $game['recommended_by'],
        'notitie' => (string) $game['note'],
        'intro' => (string) ($game['intro'] ?? ''),
        'wikipedia_id' => (string) ($game['wikipedia_id'] ?? ''),
    ];
    $platformen = $game['platformen'] ? explode('|', $game['platformen']) : [];
}

$ingediend = $game && $_SERVER['REQUEST_METHOD'] === 'POST';
if ($ingediend) {
    foreach ($velden as $veld => $_) {
        $velden[$veld] = tekst($_POST, $veld);
    }
    if ($velden['naam'] === '' || mb_strlen($velden['naam']) > 150) {
        $fouten['naam'] = 'Vul een naam van maximaal 150 tekens in.';
    }
    if (!preg_match('/^[1-9][0-9]{3}$/D', $velden['releasejaar'])) {
        $fouten['releasejaar'] = 'Vul een jaartal van vier cijfers in, bijvoorbeeld 2021.';
    }
    if ($fouten) {
        http_response_code(422);
    }
}

function invoer(string $veld, string $label, string $type, string $waarde, array $fouten, array $opties = []): void
{
    $fout = $fouten[$veld] ?? '';
    $verplicht = in_array($veld, ['naam', 'releasejaar', 'status'], true);
    $koppeling = $fout ? ' aria-invalid="true" aria-describedby="' . escape($veld) . '-fout"' : '';
    $attributen = ' id="' . escape($veld) . '" name="' . escape($veld) . '"' . ($verplicht ? ' required' : '') . $koppeling;
    ?>
    <div class="veld">
        <label for="<?= escape($veld) ?>"><?= escape($label) ?><?= $verplicht ? ' *' : '' ?></label>
        <?php if ($type === 'select'): ?>
        <select<?= $attributen ?>>
            <option value="">Kies een optie</option>
            <?php foreach ($opties as $optie): ?>
            <option <?= $waarde === $optie ? 'selected' : '' ?>><?= escape($optie) ?></option>
            <?php endforeach; ?>
        </select>
        <?php elseif ($type === 'textarea'): ?>
        <textarea<?= $attributen ?> rows="3" maxlength="280"><?= escape($waarde) ?></textarea>
        <span class="teller" id="teller"><?= mb_strlen($waarde) ?>/280</span>
        <?php else: ?>
        <input<?= $attributen ?> type="<?= escape($type) ?>" value="<?= escape($waarde) ?>" <?= in_array($veld, ['releasejaar', 'rating'], true) ? 'inputmode="numeric"' : '' ?> <?= $veld === 'releasejaar' ? 'maxlength="4"' : '' ?>>
        <?php endif; ?>
        <?php if ($fout): ?><p class="veld-fout" id="<?= escape($veld) ?>-fout"><?= escape($fout) ?></p><?php endif; ?>
    </div>
    <?php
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
    <form class="formulier" method="post" action="wijzigen.php?id=<?= (int) $game['id'] ?>" novalidate>
        <fieldset>
            <legend>Gegevens</legend>
            <div class="rij">
                <?php invoer('naam', 'Naam', 'text', $velden['naam'], $fouten); ?>
                <?php invoer('releasejaar', 'Releasejaar (4 cijfers)', 'text', $velden['releasejaar'], $fouten); ?>
            </div>
            <div class="rij">
                <fieldset class="platform-keuze">
                    <legend>Platformen *</legend>
                    <?php foreach (PLATFORMS as $platform): ?>
                    <label><input type="checkbox" name="platformen[]" value="<?= escape($platform) ?>" <?= in_array($platform, $platformen, true) ? 'checked' : '' ?>> <?= escape($platform) ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <?php invoer('genre', 'Genre', 'select', $velden['genre'], $fouten, GENRES); ?>
            </div>
            <div class="veld">
                <label for="intro">Korte beschrijving</label>
                <textarea id="intro" name="intro" rows="3" maxlength="1000"><?= escape($velden['intro']) ?></textarea>
                <input type="hidden" name="wikipedia_id" id="wikipedia_id" value="<?= escape($velden['wikipedia_id']) ?>">
            </div>
            <?php invoer('afbeelding_url', 'Afbeelding-URL', 'url', $velden['afbeelding_url'], $fouten); ?>
        </fieldset>
        <fieldset>
            <legend>Voortgang</legend>
            <div class="rij">
                <?php invoer('status', 'Status', 'select', $velden['status'], $fouten, STATUSSEN); ?>
                <?php invoer('rating', 'Rating (1–5)', 'text', $velden['rating'], $fouten); ?>
            </div>
            <h3>Persoonlijk</h3>
            <?php invoer('aangeraden_door', 'Aangeraden door', 'text', $velden['aangeraden_door'], $fouten); ?>
            <?php invoer('notitie', 'Notitie', 'textarea', $velden['notitie'], $fouten); ?>
        </fieldset>
        <div class="formulier-knoppen">
            <a href="game.php?id=<?= (int) $game['id'] ?>" class="knop">Annuleren</a>
            <button class="knop knop-primair">Wijzigingen opslaan</button>
        </div>
    </form>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../app/footer.php'; ?>
