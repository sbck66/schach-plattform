<?php
declare(strict_types=1);

use Schach\{Auth, Config, Db, Http, Layout, Migrator, Version};

require __DIR__ . '/../_intern/app/bootstrap.php';

/*
 * Installer der Schachplattform.
 * Prüft das System, richtet die Datenbank ein, schreibt _intern/config.php
 * und sperrt sich danach selbst (sobald config.php existiert).
 */

if (Config::exists()) {
    http_response_code(403);
    Layout::page('Bereits installiert', '<p>Die Schachplattform ist bereits eingerichtet. Der Installer ist deshalb gesperrt.</p>'
        . '<p><a class="knopf" href="../admin/">Zum Admin-Bereich</a></p>');
    exit;
}

Auth::startSession();

/** @return list<array{0:string,1:string,2:string}> [Prüfung, Ergebnis, ok|warn|fehler] */
function systemChecks(): array
{
    $c = [];
    $php = PHP_VERSION;
    $c[] = ['PHP-Version', $php, version_compare($php, '8.2.0', '>=') ? 'ok' : (version_compare($php, '8.1.0', '>=') ? 'warn' : 'fehler')];
    foreach (['pdo_mysql' => 'Datenbankzugriff', 'zip' => 'Update-Pakete entpacken', 'mbstring' => 'Texte', 'json' => 'JSON', 'zlib' => 'Backups komprimieren'] as $ext => $why) {
        $c[] = ["Erweiterung $ext ($why)", extension_loaded($ext) ? 'vorhanden' : 'fehlt', extension_loaded($ext) ? 'ok' : 'fehler'];
    }
    $dirs = [
        SCHACH_ROOT => 'Ordner schach (für Updates)',
        SCHACH_INTERN => 'Ordner _intern',
        SCHACH_INTERN . '/updates' => 'Ordner _intern/updates',
        SCHACH_INTERN . '/backups' => 'Ordner _intern/backups',
    ];
    foreach ($dirs as $d => $label) {
        $w = is_dir($d) && is_writable($d);
        $c[] = [$label . ' beschreibbar', $w ? 'ja' : 'nein', $w ? 'ok' : 'fehler'];
    }
    $up = min(Http::iniBytes('upload_max_filesize'), Http::iniBytes('post_max_size'));
    $c[] = ['Upload-Limit', Http::formatBytes($up) . ($up >= 0 && $up < 32 * 1024 ** 2 ? ' (größere Pakete per FTP hochladen)' : ''), $up >= 0 && $up < 8 * 1024 ** 2 ? 'warn' : 'ok'];
    $mem = Http::iniBytes('memory_limit');
    $c[] = ['Speicherlimit (memory_limit)', Http::formatBytes($mem), $mem >= 0 && $mem < 128 * 1024 ** 2 ? 'warn' : 'ok'];
    $c[] = ['Max. Laufzeit', ((int) ini_get('max_execution_time')) . ' s', 'ok'];
    $c[] = ['HTTPS', Http::isHttps() ? 'aktiv' : 'nicht aktiv – bitte SSL-Zertifikat einschalten', Http::isHttps() ? 'ok' : 'warn'];
    return $c;
}

$checks = systemChecks();
$blocking = array_filter($checks, static fn($c) => $c[2] === 'fehler');
$errors = [];
$form = [
    'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $dbPass = (string) ($_POST['db_pass'] ?? '');
    $pw1 = (string) ($_POST['admin_pw'] ?? '');
    $pw2 = (string) ($_POST['admin_pw2'] ?? '');

    if (!Auth::checkCsrf()) {
        $errors[] = 'Die Sitzung ist abgelaufen. Bitte das Formular erneut absenden.';
    }
    if ($blocking) {
        $errors[] = 'Bitte zuerst die rot markierten Punkte der Systemprüfung beheben.';
    }
    if ($form['db_name'] === '' || $form['db_user'] === '') {
        $errors[] = 'Datenbankname und Benutzer sind Pflichtfelder.';
    }
    if (mb_strlen($pw1) < 10) {
        $errors[] = 'Das Admin-Passwort muss mindestens 10 Zeichen lang sein.';
    } elseif ($pw1 !== $pw2) {
        $errors[] = 'Die beiden Admin-Passwörter stimmen nicht überein.';
    }

    if (!$errors) {
        try {
            $db = Db::connect($form['db_host'], (int) $form['db_port'], $form['db_name'], $form['db_user'], $dbPass);
            $foreign = $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()
                AND table_name NOT IN ('schema_migrations','update_log','login_attempts','settings')")->fetchColumn();
            if ((int) $foreign > 0 && empty($_POST['db_not_empty_ok'])) {
                $errors[] = "Die Datenbank enthält bereits $foreign fremde Tabelle(n). Empfohlen ist eine eigene, leere Datenbank. "
                    . 'Wenn du trotzdem fortfahren willst, setze unten das Häkchen.';
            } else {
                (new Migrator($db))->migrate();
                Config::write([
                    'db_host' => $form['db_host'],
                    'db_port' => (int) $form['db_port'],
                    'db_name' => $form['db_name'],
                    'db_user' => $form['db_user'],
                    'db_pass' => $dbPass,
                    'admin_hash' => password_hash($pw1, PASSWORD_DEFAULT),
                    'secret' => bin2hex(random_bytes(32)),
                    'force_https' => Http::isHttps(),
                    'installed_at' => date('c'),
                    'installed_version' => Version::current(),
                ]);
                $_SESSION = [];
                Layout::page('Installation abgeschlossen',
                    '<div class="meldung ok">Die Datenbank ist eingerichtet und die Konfiguration gespeichert.</div>'
                    . '<p>Der Installer ist ab jetzt gesperrt. Du kannst den Ordner <code>install</code> zusätzlich per FTP löschen; '
                    . 'nötig ist das nicht.</p>'
                    . '<p><a class="knopf" href="../admin/">Weiter zum Admin-Bereich</a></p>');
                exit;
            }
        } catch (\PDOException $e) {
            $errors[] = 'Verbindung zur Datenbank fehlgeschlagen: ' . $e->getMessage();
        } catch (\Throwable $e) {
            $errors[] = 'Fehler bei der Einrichtung: ' . $e->getMessage();
        }
    }
}

ob_start();
?>
<p>Willkommen! Dieser Assistent richtet die Schachplattform in Version <?= e(Version::current()) ?> ein.</p>

<h2>1. Systemprüfung</h2>
<table class="liste">
    <?php foreach ($checks as [$label, $value, $state]): ?>
        <tr class="<?= e($state) ?>"><td><?= e($label) ?></td><td><?= e($value) ?></td>
            <td class="status"><?= $state === 'ok' ? '✔' : ($state === 'warn' ? '⚠' : '✘') ?></td></tr>
    <?php endforeach; ?>
    <tr id="intern-check" class="warn"><td>Interner Ordner von außen gesperrt</td><td>wird geprüft …</td><td class="status">…</td></tr>
</table>
<script>
fetch('../_intern/VERSION', {cache: 'no-store'}).then(function (r) {
    var row = document.getElementById('intern-check');
    var ok = r.status === 403 || r.status === 404;
    row.className = ok ? 'ok' : 'fehler';
    row.cells[1].textContent = ok ? 'ja (HTTP ' + r.status + ')' : 'NEIN – die .htaccess-Dateien wurden nicht hochgeladen oder werden ignoriert';
    row.cells[2].textContent = ok ? '✔' : '✘';
});
</script>

<h2>2. Datenbank und Admin-Zugang</h2>
<?php foreach ($errors as $err): ?><div class="meldung fehler"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" class="formular" autocomplete="off">
    <?= Auth::csrfField() ?>
    <fieldset>
        <legend>MySQL-Datenbank (aus dem 1blu-Kundenmenü)</legend>
        <label>Datenbankserver (Host)<input name="db_host" value="<?= e($form['db_host']) ?>" required></label>
        <label>Port<input name="db_port" value="<?= e($form['db_port']) ?>" inputmode="numeric" required></label>
        <label>Datenbankname<input name="db_name" value="<?= e($form['db_name']) ?>" required></label>
        <label>Benutzername<input name="db_user" value="<?= e($form['db_user']) ?>" required></label>
        <label>Passwort<input name="db_pass" type="password"></label>
        <label class="haken"><input type="checkbox" name="db_not_empty_ok" value="1"> Datenbank enthält schon andere Tabellen – trotzdem verwenden</label>
    </fieldset>
    <fieldset>
        <legend>Admin-Passwort für die Verwaltung</legend>
        <label>Passwort (mindestens 10 Zeichen)<input name="admin_pw" type="password" minlength="10" required autocomplete="new-password"></label>
        <label>Passwort wiederholen<input name="admin_pw2" type="password" minlength="10" required autocomplete="new-password"></label>
    </fieldset>
    <button type="submit" <?= $blocking ? 'disabled' : '' ?>>Installieren</button>
</form>
<?php
Layout::page('Installation', (string) ob_get_clean());
