<?php
require __DIR__ . '/../app/games.php';
require __DIR__ . '/../app/database.php';
require __DIR__ . '/../app/formulier-sessie.php';

$snel = tekst($_GET, 'snel') === '1';

$velden = [
    'naam' => '', 'releasejaar' => '', 'genre' => '',
    'afbeelding_url' => '', 'status' => '', 'rating' => '', 'aangeraden_door' => '', 'notitie' => '', 'intro' => '', 'wikipedia_id' => '',
];
$fouten = [];
$platformen = [];
$ingediend = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($ingediend) {
    foreach ($velden as $veld => $_) {
        if ($snel && !in_array($veld, ['naam', 'releasejaar'], true)) {
            continue;
        }
        $velden[$veld] = tekst($_POST, $veld);
        if (isset($_POST[$veld]) && !is_string($_POST[$veld])) {
            $fouten[$veld] = 'Ongeldige invoer.';
        }
    }

    if ($snel) {
        $velden['status'] = 'Wishlist';
    }

    if ($velden['naam'] === '' || mb_strlen($velden['naam']) > 150) {
        $fouten['naam'] = 'Vul een naam van maximaal 150 tekens in.';
    }
    if (!preg_match('/^[1-9][0-9]{3}$/D', $velden['releasejaar'])) {
        $fouten['releasejaar'] = 'Vul een jaartal van vier cijfers in, bijvoorbeeld 2021.';
    }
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
    $wikipediaId = filter_var($velden['wikipedia_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($fouten) {
        http_response_code(422);
    } else {
        try {
            $db = database();
            $db->beginTransaction();
            $query = $db->prepare(
                'INSERT INTO games (title, image_url, platform, genre, release_year, status, rating, note, recommended_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON CONFLICT (title, release_year) DO NOTHING'
            );
            $query->execute([
                $velden['naam'],
                $velden['afbeelding_url'],
                $platformen[0],
                $velden['genre'],
                (int) $velden['releasejaar'],
                $velden['status'],
                $velden['rating'] === '' ? null : (int) $velden['rating'],
                $velden['notitie'],
                $velden['aangeraden_door'],
            ]);
            if ($query->rowCount() === 0) {
                $db->rollBack();
                $fouten['naam'] = 'Deze game bestaat al (zelfde naam en jaar).';
                http_response_code(422);
            } else {
                $gameId = $db->lastInsertId();
                $koppel = $db->prepare('INSERT INTO game_platforms (game_id, platform) VALUES (?, ?)');
                foreach (array_slice($platformen, 1) as $platform) {
                    $koppel->execute([$gameId, $platform]);
                }
                if ($velden['intro'] !== '') {
                    $db->prepare('INSERT INTO game_intros (game_id, intro, wikipedia_id) VALUES (?, ?, ?)')
                        ->execute([$gameId, $velden['intro'], $wikipediaId ?: null]);
                }
                $db->commit();
                header('Location: overzicht.php', true, 303);
                exit;
            }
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
        <input<?= $attributen ?> type="<?= escape($type) ?>" value="<?= escape($waarde) ?>" <?= in_array($veld, ['releasejaar', 'rating'], true) ? 'inputmode="numeric"' : '' ?> <?= $veld === 'releasejaar' ? 'placeholder="Bijv. 2021" maxlength="4"' : '' ?>>
        <?php endif; ?>
        <?php if ($fout): ?><p class="veld-fout" id="<?= escape($veld) ?>-fout"><?= escape($fout) ?></p><?php endif; ?>
    </div>
    <?php
}

$pagina = $snel ? 'Game op wishlist zetten' : 'Nieuwe game toevoegen';
require __DIR__ . '/../app/header.php';
?>
<main class="container">
    <div class="pagina-kop"><h1><?= escape($pagina) ?></h1></div>
    <form class="formulier" method="post" action="toevoegen.php<?= $snel ? '?snel=1' : '' ?>" novalidate>
        <input type="hidden" name="csrf" value="<?= escape($_SESSION['csrf']) ?>">
        <?php if ($ingediend): ?>
        <p class="melding" role="status">Controleer de gemarkeerde velden.</p>
        <?php endif; ?>
        <fieldset>
            <legend>Gegevens</legend>
            <?php if (!$snel): ?>
            <div class="game-picker" id="game-picker" hidden>
                <div class="picker-invoer">
                    <label>Zoek op Wikipedia<input id="catalogus-zoek" type="search" minlength="2" maxlength="80" placeholder="Bijv. Bloodborne" autocomplete="off"></label>
                    <button class="knop" id="catalogus-knop" type="button">Zoeken</button>
                </div>
                <p id="catalogus-melding" role="status"></p>
                <ul class="picker-resultaten" id="catalogus-resultaten" aria-label="Zoekresultaten" hidden></ul>
            </div>
            <?php endif; ?>
            <div class="rij">
                <?php invoer('naam', 'Naam', 'text', $velden['naam'], $fouten); ?>
                <?php invoer('releasejaar', 'Releasejaar (4 cijfers)', 'text', $velden['releasejaar'], $fouten); ?>
            </div>
            <div class="rij">
                <fieldset class="platform-keuze"<?= isset($fouten['platformen']) ? ' aria-describedby="platform-fout"' : '' ?>>
                    <legend>Platformen *</legend>
                    <?php foreach (PLATFORMS as $platform): ?>
                    <label><input type="checkbox" name="platformen[]" value="<?= escape($platform) ?>" <?= in_array($platform, $platformen, true) ? 'checked' : '' ?>> <?= escape($platform) ?></label>
                    <?php endforeach; ?>
                    <?php if (isset($fouten['platformen'])): ?>
                    <p class="veld-fout" id="platform-fout"><?= escape($fouten['platformen']) ?></p>
                    <?php endif; ?>
                </fieldset>
                <?php if (!$snel) invoer('genre', 'Genre', 'select', $velden['genre'], $fouten, GENRES); ?>
            </div>
            <?php if (!$snel): ?>
            <div class="veld">
                <label for="intro">Korte beschrijving</label>
                <textarea id="intro" name="intro" rows="3" maxlength="1000"><?= escape($velden['intro']) ?></textarea>
                <?php if (isset($fouten['intro'])): ?><p class="veld-fout"><?= escape($fouten['intro']) ?></p><?php endif; ?>
                <input type="hidden" name="wikipedia_id" id="wikipedia_id" value="<?= escape($velden['wikipedia_id']) ?>">
            </div>
            <?php invoer('afbeelding_url', 'Afbeelding-URL', 'url', $velden['afbeelding_url'], $fouten); ?>
            <?php endif; ?>
        </fieldset>
        <?php if (!$snel): ?>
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
        <?php endif; ?>
        <div class="formulier-knoppen">
            <a href="overzicht.php" class="knop">Annuleren</a>
            <button class="knop knop-primair"><?= $snel ? 'Op wishlist zetten' : 'Game toevoegen' ?></button>
        </div>
    </form>
</main>
<?php require __DIR__ . '/../app/footer.php'; ?>
