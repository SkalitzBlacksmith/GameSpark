<?php
require __DIR__ . '/../app/games.php';
require __DIR__ . '/../app/database.php';

$id = filter_var(tekst($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$game = false;
if ($id !== false) {
    try {
        $db = database();
        $query = $db->prepare('SELECT games_met_platformen.*, intro, wikipedia_id FROM games_met_platformen LEFT JOIN game_intros ON game_id = id WHERE id = ?');
        $query->execute([$id]);
        $game = $query->fetch();
        $query->closeCursor();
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
    $platformen = [];
    $keuzes = $_POST['platformen'] ?? [];
    if (is_array($keuzes)) {
        $platformen = array_values(array_intersect(PLATFORMS, array_filter($keuzes, 'is_string')));
    }
    if (!$platformen || !is_array($keuzes) || count($platformen) !== count($keuzes)) {
        $fouten['platformen'] = 'Kies minstens één geldig platform.';
    }
    foreach (['status' => STATUSSEN, 'genre' => ['', ...GENRES]] as $veld => $opties) {
        if (!in_array($velden[$veld], $opties, true)) {
            $fouten[$veld] = 'Kies een geldige optie.';
        }
    }
    if ($velden['rating'] !== '' && !in_array($velden['rating'], ['1', '2', '3', '4', '5'], true)) {
        $fouten['rating'] = 'Kies een geheel getal van 1 tot en met 5.';
    }
    if ($velden['afbeelding_url'] !== '' && (strlen($velden['afbeelding_url']) > 2048 || afbeeldingUrl($velden['afbeelding_url']) === '')) {
        $fouten['afbeelding_url'] = 'Vul een geldige http- of https-link in.';
    }
    if (mb_strlen($velden['notitie']) > 280) {
        $fouten['notitie'] = 'Gebruik maximaal 280 tekens.';
    }
    if (mb_strlen($velden['aangeraden_door']) > 100) {
        $fouten['aangeraden_door'] = 'Gebruik maximaal 100 tekens.';
    }
    if (mb_strlen($velden['intro']) > 1000) {
        $fouten['intro'] = 'Gebruik maximaal 1000 tekens.';
    }
    if (!isset($fouten['naam']) && !isset($fouten['releasejaar'])) {
        try {
            $db = database();
            $dubbel = $db->prepare('SELECT id FROM games WHERE title = ? AND release_year = ? AND id != ?');
            $dubbel->execute([$velden['naam'], (int) $velden['releasejaar'], $game['id']]);
            if ($dubbel->fetch()) {
                $fouten['naam'] = 'Deze game bestaat al (zelfde naam en jaar).';
            }
            $dubbel = null;
        } catch (PDOException $uitzondering) {
            error_log($uitzondering->getMessage());
            $fouten['naam'] = 'Controleren lukt nu niet. Probeer het later opnieuw.';
        }
    }
    if ($fouten) {
        http_response_code(422);
    } else {
        try {
            $db ??= database();
            $db->beginTransaction();
            $db->prepare(
                'UPDATE games SET title = ?, image_url = ?, platform = ?, genre = ?, release_year = ?,
                 status = ?, rating = ?, note = ?, recommended_by = ? WHERE id = ?'
            )->execute([
                $velden['naam'],
                $velden['afbeelding_url'],
                $platformen[0],
                $velden['genre'],
                (int) $velden['releasejaar'],
                $velden['status'],
                $velden['rating'] === '' ? null : (int) $velden['rating'],
                $velden['notitie'],
                $velden['aangeraden_door'],
                $game['id'],
            ]);
            $db->prepare('DELETE FROM game_platforms WHERE game_id = ?')->execute([$game['id']]);
            $koppel = $db->prepare('INSERT INTO game_platforms (game_id, platform) VALUES (?, ?)');
            foreach ($platformen as $platform) {
                $koppel->execute([$game['id'], $platform]);
            }
            $wikipediaId = filter_var($velden['wikipedia_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($velden['intro'] !== '') {
                $db->prepare('INSERT INTO game_intros (game_id, intro, wikipedia_id) VALUES (?, ?, ?)
                              ON CONFLICT (game_id) DO UPDATE SET intro = excluded.intro, wikipedia_id = excluded.wikipedia_id')
                    ->execute([$game['id'], $velden['intro'], $wikipediaId ?: null]);
            } else {
                $db->prepare('DELETE FROM game_intros WHERE game_id = ?')->execute([$game['id']]);
            }
            $db->commit();
            header('Location: game.php?id=' . (int) $game['id'], true, 303);
            exit;
        } catch (PDOException $uitzondering) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log($uitzondering->getMessage());
            http_response_code(503);
            $fouten['naam'] = 'Opslaan lukt nu niet. Probeer het later opnieuw.';
        }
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
                    <?php if (isset($fouten['platformen'])): ?>
                    <p class="veld-fout" id="platform-fout"><?= escape($fouten['platformen']) ?></p>
                    <?php endif; ?>
                </fieldset>
                <?php invoer('genre', 'Genre', 'select', $velden['genre'], $fouten, GENRES); ?>
            </div>
            <div class="veld">
                <label for="intro">Korte beschrijving</label>
                <textarea id="intro" name="intro" rows="3" maxlength="1000"><?= escape($velden['intro']) ?></textarea>
                <?php if (isset($fouten['intro'])): ?><p class="veld-fout"><?= escape($fouten['intro']) ?></p><?php endif; ?>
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
