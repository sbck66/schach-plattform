<?php
declare(strict_types=1);

use Schach\{Auth, Config, Db, Http, Layout, Log, Maintenance, Migrator, Package, Updater, Version};

require __DIR__ . '/../_intern/app/bootstrap.php';

/*
 * Admin-Bereich: Anmeldung, Übersicht, Updates einspielen, Sicherungen, Protokoll.
 */

if (!Config::exists()) {
    Http::redirect('../install/');
}
Http::requireHttps((bool) Config::get('force_https', false));
Auth::startSession();

$self = 'index.php';
$nav = [
    "$self" => 'Übersicht',
    "$self?p=updates" => 'Updates',
    "$self?p=backups" => 'Sicherungen',
    "$self?p=log" => 'Protokoll',
    "$self?p=password" => 'Passwort',
    "$self?p=logout" => 'Abmelden',
];
$page = (string) ($_GET['p'] ?? 'home');

// ---------- Anmeldung ----------
if (!Auth::loggedIn()) {
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $error = Auth::checkCsrf()
            ? Auth::attempt((string) ($_POST['password'] ?? ''))
            : 'Die Sitzung ist abgelaufen. Bitte erneut versuchen.';
        if ($error === null) {
            Http::redirect($self);
        }
    }
    Layout::page('Anmelden',
        ($error ? '<div class="meldung fehler">' . e($error) . '</div>' : '')
        . '<form method="post" class="formular schmal">' . Auth::csrfField()
        . '<label>Admin-Passwort<input type="password" name="password" required autofocus autocomplete="current-password"></label>'
        . '<button type="submit">Anmelden</button></form>');
    exit;
}

// ---------- Aktionen (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        Layout::flash('fehler', 'Die Datei ist größer als das Upload-Limit des Servers ('
            . Http::formatBytes(Http::iniBytes('post_max_size')) . '). Bitte per FTP nach _intern/updates/ hochladen.');
        Http::redirect("$self?p=updates");
    }
    if (!Auth::checkCsrf()) {
        Layout::flash('fehler', 'Die Sitzung ist abgelaufen. Bitte die Aktion wiederholen.');
        Http::redirect($self);
    }
    $action = (string) ($_POST['action'] ?? '');
    $updater = new Updater(Db::get());
    try {
        switch ($action) {
            case 'upload':
                $name = $updater->storeUpload($_FILES['package'] ?? []);
                Layout::flash('ok', "Paket $name hochgeladen. Bitte prüfen und einspielen.");
                Http::redirect("$self?p=package&name=" . rawurlencode($name));
            case 'apply':
                $meta = $updater->apply((string) ($_POST['name'] ?? ''));
                Layout::flash('ok', "Update auf Version {$meta['to']} erfolgreich eingespielt. "
                    . (count($meta['saved_files']) + count($meta['new_files'])) . ' Dateien, '
                    . count($meta['migrations']) . ' Datenbank-Migration(en).');
                Http::redirect($self);
            case 'delete_package':
                $updater->deletePackage((string) ($_POST['name'] ?? ''));
                Layout::flash('ok', 'Paket gelöscht.');
                Http::redirect("$self?p=updates");
            case 'rollback':
                $meta = $updater->rollback((string) ($_POST['id'] ?? ''));
                Layout::flash('ok', "Zurückgesetzt auf Version {$meta['from']}.");
                Http::redirect("$self?p=backups");
            case 'delete_backup':
                $updater->deleteBackup((string) ($_POST['id'] ?? ''));
                Layout::flash('ok', 'Sicherung gelöscht.');
                Http::redirect("$self?p=backups");
            case 'maintenance':
                if (!empty($_POST['on'])) {
                    Maintenance::on('manuell');
                    Log::write('wartung', 'an', 'Wartungsmodus manuell eingeschaltet');
                } else {
                    Maintenance::off();
                    Log::write('wartung', 'aus', 'Wartungsmodus ausgeschaltet');
                }
                Http::redirect($self);
            case 'migrate':
                $done = [];
                (new Migrator(Db::get()))->migrate($done);
                Log::write('migration', 'ok', 'Manuell ausgeführt: ' . implode(', ', $done));
                Layout::flash('ok', $done ? 'Ausgeführt: ' . implode(', ', $done) : 'Keine offenen Migrationen.');
                Http::redirect($self);
            case 'password':
                $old = (string) ($_POST['old'] ?? '');
                $new = (string) ($_POST['new'] ?? '');
                if (!password_verify($old, (string) Config::get('admin_hash'))) {
                    throw new RuntimeException('Das bisherige Passwort ist falsch.');
                }
                if (mb_strlen($new) < 10 || $new !== (string) ($_POST['new2'] ?? '')) {
                    throw new RuntimeException('Das neue Passwort muss mindestens 10 Zeichen haben und zweimal gleich eingegeben werden.');
                }
                Config::set('admin_hash', password_hash($new, PASSWORD_DEFAULT));
                Log::write('passwort', 'ok', 'Admin-Passwort geändert');
                Layout::flash('ok', 'Passwort geändert.');
                Http::redirect($self);
            default:
                throw new RuntimeException('Unbekannte Aktion.');
        }
    } catch (Throwable $e) {
        Layout::flash('fehler', $e->getMessage());
        $back = match ($action) {
            'apply' => "$self?p=package&name=" . rawurlencode((string) ($_POST['name'] ?? '')),
            'rollback', 'delete_backup' => "$self?p=backups",
            'upload', 'delete_package' => "$self?p=updates",
            'password' => "$self?p=password",
            default => $self,
        };
        Http::redirect($back);
    }
}

// ---------- Seiten (GET) ----------
$csrf = Auth::csrfField();
$fmtDate = static fn(int|string $t): string => date('d.m.Y H:i', is_int($t) ? $t : (int) strtotime($t));

switch ($page) {
    case 'logout':
        Auth::logout();
        Http::redirect($self);

    case 'updates':
        $updater = new Updater(Db::get());
        $limit = min(Http::iniBytes('upload_max_filesize'), Http::iniBytes('post_max_size'));
        $rows = '';
        foreach ($updater->listPackages() as $p) {
            $rows .= '<tr><td><a href="' . e("$self?p=package&name=" . rawurlencode($p['name'])) . '">' . e($p['name']) . '</a></td>'
                . '<td>' . e(Http::formatBytes($p['size'])) . '</td><td>' . e($fmtDate($p['mtime'])) . '</td></tr>';
        }
        Layout::page('Updates',
            '<p>Installiert ist Version <strong>' . e(Version::current()) . '</strong>.</p>'
            . '<h2>Paket hochladen</h2>'
            . '<form method="post" enctype="multipart/form-data" class="formular">' . $csrf
            . '<input type="hidden" name="action" value="upload">'
            . '<label>Update-Paket (.zip)<input type="file" name="package" accept=".zip,application/zip" required></label>'
            . '<button type="submit">Hochladen</button></form>'
            . '<p class="hinweis">Upload-Limit des Servers: ' . e(Http::formatBytes($limit))
            . '. Größere Pakete per FTP in den Ordner <code>schach/_intern/updates/</code> laden; sie erscheinen dann unten in der Liste.</p>'
            . '<h2>Vorhandene Pakete</h2>'
            . ($rows ? '<table class="liste"><tr><th>Datei</th><th>Größe</th><th>Hochgeladen</th></tr>' . $rows . '</table>'
                : '<p>Noch keine Pakete vorhanden.</p>'),
            $nav, "$self?p=updates");
        exit;

    case 'package':
        $updater = new Updater(Db::get());
        $name = (string) ($_GET['name'] ?? '');
        try {
            $pkg = Package::open($updater->packagePath($name));
        } catch (Throwable $e) {
            Layout::flash('fehler', $e->getMessage());
            Http::redirect("$self?p=updates");
        }
        $ok = $pkg->validate(Version::current());
        $m = $pkg->manifest;
        $body = '<table class="liste">'
            . '<tr><td>Datei</td><td>' . e($name) . '</td></tr>'
            . '<tr><td>SHA-256 der Datei</td><td><code class="hash">' . e($pkg->sha256) . '</code></td></tr>'
            . '<tr><td>Version</td><td>' . e(Version::current()) . ' → <strong>' . e((string) ($m['version'] ?? '?')) . '</strong></td></tr>'
            . '<tr><td>Mindestversion</td><td>' . e((string) ($m['min_version'] ?? '?')) . '</td></tr>'
            . '<tr><td>Erstellt</td><td>' . e((string) ($m['created'] ?? '?')) . '</td></tr>'
            . '<tr><td>Dateien</td><td>' . count($pkg->files()) . ' neu/geändert, ' . count($pkg->deletes()) . ' zu löschen</td></tr>'
            . '<tr><td>Gesicherte Tabellen</td><td>' . e(implode(', ', $pkg->backupTables()) ?: '–') . '</td></tr>'
            . '</table>'
            . '<p class="hinweis">Vergleiche die SHA-256-Prüfsumme mit der, die du zusammen mit dem Paket bekommen hast.</p>';
        foreach ($pkg->errors as $err) {
            $body .= '<div class="meldung fehler">' . e($err) . '</div>';
        }
        if ($pkg->changelog !== '') {
            $body .= '<h2>Änderungen</h2><pre class="changelog">' . e($pkg->changelog) . '</pre>';
        }
        if ($ok) {
            $body .= '<form method="post" class="formular" onsubmit="this.querySelector(\'button\').disabled=true;this.querySelector(\'button\').textContent=\'Wird eingespielt …\'">' . $csrf
                . '<input type="hidden" name="action" value="apply"><input type="hidden" name="name" value="' . e($name) . '">'
                . '<p>Vor dem Einspielen wird automatisch eine Sicherung angelegt. Während des Updates sehen Besucher kurz eine Wartungsseite.</p>'
                . '<button type="submit">Jetzt einspielen</button></form>';
        }
        $body .= '<form method="post" class="inline">' . $csrf . '<input type="hidden" name="action" value="delete_package">'
            . '<input type="hidden" name="name" value="' . e($name) . '"><button class="leise" type="submit">Paket löschen</button></form>';
        $body .= '<details><summary>Dateiliste</summary><ul class="dateien">';
        foreach (array_keys($pkg->files()) as $f) {
            $body .= '<li>' . e((string) $f) . '</li>';
        }
        foreach ($pkg->deletes() as $f) {
            $body .= '<li class="geloescht">' . e($f) . ' (wird gelöscht)</li>';
        }
        $body .= '</ul></details>';
        Layout::page('Paket prüfen', $body, $nav, "$self?p=updates");
        exit;

    case 'backups':
        $updater = new Updater(Db::get());
        $current = Version::current();
        $rows = '';
        $status = ['done' => 'eingespielt', 'rolled_back' => 'zurückgesetzt', 'running' => 'unterbrochen', 'rollback_failed' => 'FEHLER beim Zurücksetzen'];
        foreach ($updater->listBackups() as $b) {
            $canRollback = ($b['status'] ?? '') === 'done' && ($b['to'] ?? '') === $current;
            $actions = '';
            if ($canRollback) {
                $actions .= '<form method="post" class="inline" onsubmit="return confirm(\'Wirklich auf Version ' . e((string) $b['from']) . ' zurücksetzen?\')">' . $csrf
                    . '<input type="hidden" name="action" value="rollback"><input type="hidden" name="id" value="' . e((string) $b['id']) . '">'
                    . '<button type="submit">Zurücksetzen auf ' . e((string) $b['from']) . '</button></form> ';
            }
            $actions .= '<form method="post" class="inline" onsubmit="return confirm(\'Sicherung endgültig löschen?\')">' . $csrf
                . '<input type="hidden" name="action" value="delete_backup"><input type="hidden" name="id" value="' . e((string) $b['id']) . '">'
                . '<button class="leise" type="submit">Löschen</button></form>';
            $rows .= '<tr><td>' . e($fmtDate((string) $b['created_at'])) . '</td>'
                . '<td>' . e((string) $b['from']) . ' → ' . e((string) $b['to']) . '</td>'
                . '<td>' . e($status[$b['status']] ?? (string) $b['status'])
                . (!empty($b['error']) ? '<br><small>' . e((string) $b['error']) . '</small>' : '') . '</td>'
                . '<td>' . e(Http::formatBytes((int) $b['size'])) . '</td><td>' . $actions . '</td></tr>';
        }
        Layout::page('Sicherungen',
            '<p>Vor jedem Update wird eine Sicherung der betroffenen Dateien und Tabellen angelegt. '
            . 'Zurücksetzen ist immer für das zuletzt eingespielte Update möglich.</p>'
            . ($rows ? '<table class="liste"><tr><th>Datum</th><th>Update</th><th>Status</th><th>Größe</th><th></th></tr>' . $rows . '</table>'
                : '<p>Noch keine Sicherungen vorhanden.</p>'),
            $nav, "$self?p=backups");
        exit;

    case 'log':
        $rows = '';
        foreach (Log::recent(200) as $l) {
            $rows .= '<tr class="' . ($l['status'] === 'fehler' ? 'fehler' : '') . '"><td>' . e($fmtDate((string) $l['created_at'])) . '</td>'
                . '<td>' . e((string) $l['action']) . '</td><td>' . e((string) $l['status']) . '</td>'
                . '<td>' . e(($l['from_version'] ?? '') . ($l['to_version'] ? ' → ' . $l['to_version'] : '')) . '</td>'
                . '<td>' . e((string) $l['message']) . '</td></tr>';
        }
        Layout::page('Protokoll',
            $rows ? '<table class="liste"><tr><th>Zeit</th><th>Aktion</th><th>Status</th><th>Version</th><th>Meldung</th></tr>' . $rows . '</table>'
                : '<p>Noch keine Einträge.</p>',
            $nav, "$self?p=log");
        exit;

    case 'password':
        Layout::page('Passwort ändern',
            '<form method="post" class="formular schmal">' . $csrf . '<input type="hidden" name="action" value="password">'
            . '<label>Bisheriges Passwort<input type="password" name="old" required autocomplete="current-password"></label>'
            . '<label>Neues Passwort (mind. 10 Zeichen)<input type="password" name="new" minlength="10" required autocomplete="new-password"></label>'
            . '<label>Neues Passwort wiederholen<input type="password" name="new2" minlength="10" required autocomplete="new-password"></label>'
            . '<button type="submit">Ändern</button></form>',
            $nav, "$self?p=password");
        exit;

    default:
        $db = Db::get();
        $migrator = new Migrator($db);
        $pending = $migrator->pending();
        $dbVersion = (string) $db->query('SELECT VERSION()')->fetchColumn();
        $dbSize = (int) $db->query('SELECT COALESCE(SUM(data_length + index_length),0) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
        $maint = Maintenance::active();
        $body = '<table class="liste">'
            . '<tr><td>Installierte Version</td><td><strong>' . e(Version::current()) . '</strong></td></tr>'
            . '<tr><td>PHP</td><td>' . e(PHP_VERSION) . '</td></tr>'
            . '<tr><td>Datenbank</td><td>' . e($dbVersion) . ', ' . e(Http::formatBytes($dbSize)) . '</td></tr>'
            . '<tr><td>Migrationen</td><td>' . count($migrator->applied()) . ' ausgeführt'
            . ($pending ? ', <strong>' . count($pending) . ' offen</strong>' : ', keine offen') . '</td></tr>'
            . '<tr><td>Wartungsmodus</td><td>' . ($maint ? '<strong>AN</strong>' : 'aus') . '</td></tr>'
            . '<tr><td>Installiert am</td><td>' . e($fmtDate((string) Config::get('installed_at', 'now'))) . '</td></tr>'
            . '</table>';
        if ($pending) {
            $body .= '<form method="post" class="inline">' . $csrf . '<input type="hidden" name="action" value="migrate">'
                . '<button type="submit">Offene Migrationen ausführen</button></form> ';
        }
        $body .= '<form method="post" class="inline">' . $csrf . '<input type="hidden" name="action" value="maintenance">'
            . ($maint ? '<button type="submit">Wartungsmodus ausschalten</button>'
                : '<input type="hidden" name="on" value="1"><button class="leise" type="submit">Wartungsmodus einschalten</button>')
            . '</form>';
        $body .= '<p><a href="../" target="_blank" rel="noopener">Plattform öffnen ↗</a></p>';
        Layout::page('Übersicht', $body, $nav, $self);
        exit;
}
