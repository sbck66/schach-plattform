<?php
declare(strict_types=1);

use Schach\{Auth, Config, DataImport, Db, Duelle, Http, Layout, Log, Mailer, Maintenance, Migrator, Package, Updater, Version};

defined('SCHACH') || exit;

/*
 * Verwaltung (früher /admin/): Übersicht, Updates, Daten, Sicherungen, Protokoll, Anmeldung.
 * Wird von index.php eingebunden, wenn man angemeldet ist und ?p=… aufruft
 * oder ein Formular der Verwaltung absendet.
 */

$self = './';
$nav = [
    "$self?p=home" => 'Übersicht',
    "$self?p=updates" => 'Updates',
    "$self?p=data" => 'Daten',
    "$self?p=backups" => 'Sicherungen',
    "$self?p=log" => 'Protokoll',
    "$self?p=einstellungen" => 'Einstellungen',
    "$self?p=anmeldung" => 'Anmeldung',
];
$home = "$self?p=home";
$page = (string) ($_GET['p'] ?? 'home');

// ---------- Aktionen (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        Layout::flash('fehler', 'Die Datei ist größer als das Upload-Limit des Servers ('
            . Http::formatBytes(Http::iniBytes('post_max_size')) . '). Bitte per FTP nach _intern/updates/ hochladen.');
        Http::redirect("$self?p=updates");
    }
    if (!Auth::checkCsrf()) {
        Layout::flash('fehler', 'Die Sitzung ist abgelaufen. Bitte die Aktion wiederholen.');
        Http::redirect($home);
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'data_step' || $action === 'data_finish') {
        // Schritte des Datenimports: werden per JavaScript aufgerufen und antworten mit JSON.
        try {
            $imp = new DataImport(Db::get());
            Http::json($action === 'data_step' ? ['state' => $imp->step()] : ['info' => $imp->finish()]);
        } catch (Throwable $e) {
            Log::write('daten', 'fehler', $e->getMessage());
            Http::json(['error' => $e->getMessage()], 500);
        }
    }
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
                Http::redirect($home);
            case 'data_start':
                (new DataImport(Db::get()))->start($updater->packagePath((string) ($_POST['name'] ?? '')));
                Http::redirect("$self?p=data");
            case 'data_cancel':
                (new DataImport(Db::get()))->cancel();
                Layout::flash('ok', 'Import abgebrochen. Die bisherigen Daten bleiben aktiv.');
                Http::redirect("$self?p=data");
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
                Http::redirect($home);
            case 'migrate':
                $done = [];
                (new Migrator(Db::get()))->migrate($done);
                Log::write('migration', 'ok', 'Manuell ausgeführt: ' . implode(', ', $done));
                Layout::flash('ok', $done ? 'Ausgeführt: ' . implode(', ', $done) : 'Keine offenen Migrationen.');
                Http::redirect($home);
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
                Auth::logoutEverywhere(true);
                Log::write('passwort', 'ok', 'Passwort geändert, alle anderen Geräte abgemeldet');
                Layout::flash('ok', 'Passwort geändert. Alle anderen Geräte wurden abgemeldet.');
                Http::redirect("$self?p=anmeldung");
            case 'einstellungen':
                $name = trim((string) ($_POST['spielername'] ?? ''));
                $mail = trim((string) ($_POST['mail_an'] ?? ''));
                if (mb_strlen($name) > 60) {
                    throw new RuntimeException('Der Name darf höchstens 60 Zeichen haben.');
                }
                if ($mail !== '' && !Mailer::valid($mail)) {
                    throw new RuntimeException('Die E-Mail-Adresse ist ungültig.');
                }
                Config::set('spielername', $name);
                Config::set('mail_an', $mail);
                Layout::flash('ok', 'Gespeichert.');
                Http::redirect("$self?p=einstellungen");
            case 'testmail':
                $mail = (string) Config::get('mail_an', '');
                if (!Mailer::valid($mail)) {
                    throw new RuntimeException('Bitte zuerst eine E-Mail-Adresse speichern.');
                }
                if (Mailer::send($mail, 'Test der Schachplattform', 'Diese E-Mail kam von deiner Schachplattform. Benachrichtigungen funktionieren.')) {
                    Layout::flash('ok', "Test-E-Mail an $mail verschickt. Bitte auch im Spam-Ordner nachsehen.");
                } else {
                    Layout::flash('fehler', 'Der Server hat die E-Mail nicht angenommen. Beim Webhoster prüfen, ob PHP-mail() erlaubt ist.');
                }
                Http::redirect("$self?p=einstellungen");
            case 'logout_all':
                Auth::logoutEverywhere(false);
                Log::write('login', 'ok', 'Überall abgemeldet');
                Http::redirect($self);
            default:
                throw new RuntimeException('Unbekannte Aktion.');
        }
    } catch (Throwable $e) {
        Layout::flash('fehler', $e->getMessage());
        $back = match ($action) {
            'apply', 'data_start' => "$self?p=package&name=" . rawurlencode((string) ($_POST['name'] ?? '')),
            'data_cancel' => "$self?p=data",
            'rollback', 'delete_backup' => "$self?p=backups",
            'upload', 'delete_package' => "$self?p=updates",
            'password' => "$self?p=anmeldung",
            'einstellungen', 'testmail' => "$self?p=einstellungen",
            default => $home,
        };
        Http::redirect($back);
    }
}

// ---------- Seiten (GET) ----------
$csrf = Auth::csrfField();
$fmtDate = static fn(int|string $t): string => date('d.m.Y H:i', is_int($t) ? $t : (int) strtotime($t));

switch ($page) {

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
        if ($pkg->isData()) {
            $body = '<table class="liste">'
                . '<tr><td>Datei</td><td>' . e($name) . '</td></tr>'
                . '<tr><td>SHA-256 der Datei</td><td><code class="hash">' . e($pkg->sha256) . '</code></td></tr>'
                . '<tr><td>Art</td><td>Datenpaket Eröffnungsdatenbank</td></tr>'
                . '<tr><td>Datenstand</td><td><strong>' . e((string) ($m['version'] ?? '?')) . '</strong></td></tr>'
                . '<tr><td>Einträge</td><td>' . e(number_format((int) ($m['rows'] ?? 0), 0, ',', '.')) . ' in ' . count($pkg->chunks()) . ' Blöcken</td></tr>'
                . '<tr><td>Mindestversion</td><td>' . e((string) ($m['min_version'] ?? '?')) . '</td></tr>'
                . '<tr><td>Erstellt</td><td>' . e((string) ($m['created'] ?? '?')) . '</td></tr>'
                . '</table>';
            foreach ($pkg->errors as $err) {
                $body .= '<div class="meldung fehler">' . e($err) . '</div>';
            }
            if ($pkg->changelog !== '') {
                $body .= '<h2>Inhalt</h2><pre class="changelog">' . e($pkg->changelog) . '</pre>';
            }
            if ($ok) {
                $body .= '<form method="post" class="formular">' . $csrf
                    . '<input type="hidden" name="action" value="data_start"><input type="hidden" name="name" value="' . e($name) . '">'
                    . '<p>Die Daten werden stückweise in eine neue Tabelle geladen. Die Seite bleibt dabei nutzbar; '
                    . 'erst am Ende werden die alten Daten in einem Schritt ersetzt. Das Fenster muss während des Imports geöffnet bleiben.</p>'
                    . '<button type="submit">Import starten</button></form>';
            }
            $body .= '<form method="post" class="inline">' . $csrf . '<input type="hidden" name="action" value="delete_package">'
                . '<input type="hidden" name="name" value="' . e($name) . '"><button class="leise" type="submit">Paket löschen</button></form>';
            Layout::page('Datenpaket prüfen', $body, $nav, "$self?p=data");
            exit;
        }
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

    case 'data':
        $db = Db::get();
        $imp = new DataImport($db);
        $info = Db::tableExists($db, DataImport::TABLE) ? $imp->info() : null;
        $state = Db::tableExists($db, DataImport::TABLE) ? $imp->state() : null;
        $body = '<h2>Eröffnungsdatenbank</h2>';
        if (!Db::tableExists($db, DataImport::TABLE)) {
            $body .= '<p>Die Tabelle fehlt noch. Bitte zuerst das Programm-Update 0.4.0 einspielen.</p>';
        } elseif ($info) {
            $src = '';
            foreach ((array) ($info['sources'] ?? []) as $label => $desc) {
                $src .= '<tr><td>' . e((string) $label) . '</td><td>' . e(is_scalar($desc) ? (string) $desc : json_encode($desc, JSON_UNESCAPED_UNICODE)) . '</td></tr>';
            }
            $body .= '<table class="liste"><tr><td>Datenstand</td><td><strong>' . e((string) $info['version']) . '</strong></td></tr>'
                . '<tr><td>Einträge</td><td>' . e(number_format((int) $info['rows'], 0, ',', '.')) . '</td></tr>'
                . '<tr><td>Eingespielt am</td><td>' . e($fmtDate((string) $info['imported_at'])) . '</td></tr>' . $src . '</table>';
        } else {
            $body .= '<p>Noch keine Daten eingespielt. Die Ansicht „Eröffnungen“ zeigt dann nur die Eröffnungsnamen, aber keine Zugstatistik.</p>';
        }
        if ($state) {
            $pct = $state['chunks'] ? (int) floor(100 * $state['next'] / $state['chunks']) : 0;
            $body .= '<h2>Import läuft</h2>'
                . '<p>' . e((string) $state['file']) . ' (Datenstand ' . e((string) $state['version']) . ')</p>'
                . '<progress id="fortschritt" max="' . (int) $state['chunks'] . '" value="' . (int) $state['next'] . '"></progress> '
                . '<span id="prozent">' . $pct . ' %</span>'
                . '<p id="status" class="hinweis">Bitte dieses Fenster geöffnet lassen.</p>'
                . '<form method="post" class="inline" onsubmit="return confirm(\'Import abbrechen?\')">' . $csrf
                . '<input type="hidden" name="action" value="data_cancel"><button class="leise" type="submit">Abbrechen</button></form>'
                . '<script>(function(){'
                . 'var csrf=' . json_encode(Auth::csrfToken()) . ',bar=document.getElementById("fortschritt"),pct=document.getElementById("prozent"),st=document.getElementById("status"),fehler=0;'
                . 'function post(a){var f=new FormData();f.append("action",a);f.append("csrf",csrf);return fetch(' . json_encode($self) . ',{method:"POST",body:f,credentials:"same-origin"}).then(function(r){return r.json().then(function(j){if(!r.ok||j.error)throw new Error(j.error||("HTTP "+r.status));return j;});});}'
                . 'function weiter(){post("data_step").then(function(j){var s=j.state;fehler=0;bar.value=s.next;pct.textContent=Math.floor(100*s.next/s.chunks)+" %";'
                . 'st.textContent=s.rows.toLocaleString("de-DE")+" Einträge geladen …";'
                . 'if(s.next>=s.chunks){st.textContent="Daten werden aktiviert …";return post("data_finish").then(function(){location.href=' . json_encode("$self?p=data&fertig=1") . ';});}'
                . 'weiter();}).catch(function(e){fehler++;if(fehler<4){st.textContent="Fehler, neuer Versuch: "+e.message;setTimeout(weiter,3000);}else{st.textContent="Import angehalten: "+e.message+" – Seite neu laden, um fortzusetzen.";}});}'
                . 'weiter();})();</script>';
        } else {
            if (isset($_GET['fertig'])) {
                $body .= '<div class="meldung ok">Import abgeschlossen. Die neuen Daten sind aktiv.</div>';
            }
            $rows = '';
            foreach ((new Updater($db))->listPackages() as $p) {
                try {
                    $pk = Package::open(Updater::updatesDir() . '/' . $p['name']);
                } catch (Throwable) {
                    continue;
                }
                if (!$pk->isData()) {
                    continue;
                }
                $rows .= '<tr><td><a href="' . e("$self?p=package&name=" . rawurlencode($p['name'])) . '">' . e($p['name']) . '</a></td>'
                    . '<td>' . e((string) ($pk->manifest['version'] ?? '?')) . '</td>'
                    . '<td>' . e(Http::formatBytes($p['size'])) . '</td></tr>';
            }
            $body .= '<h2>Datenpakete</h2>'
                . ($rows ? '<table class="liste"><tr><th>Datei</th><th>Datenstand</th><th>Größe</th></tr>' . $rows . '</table>'
                    : '<p>Keine Datenpakete vorhanden.</p>')
                . '<p class="hinweis">Datenpakete werden wie Updates unter „Updates“ hochgeladen oder per FTP nach '
                . '<code>schach/_intern/updates/</code> kopiert. Danach hier anklicken und importieren.</p>';
        }
        Layout::page('Daten', $body, $nav, "$self?p=data");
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

    case 'einstellungen':
        Layout::page('Einstellungen',
            '<h2>Mensch gegen Mensch</h2>'
            . '<form method="post" class="formular">' . $csrf . '<input type="hidden" name="action" value="einstellungen">'
            . '<label>Dein Name (sieht dein Gegner)<input type="text" name="spielername" maxlength="60" value="' . e((string) Config::get('spielername', '')) . '" placeholder="' . e(Duelle::hostName()) . '"></label>'
            . '<label>E-Mail für Benachrichtigungen im Fernschach<input type="email" name="mail_an" maxlength="190" value="' . e((string) Config::get('mail_an', '')) . '" placeholder="name@beispiel.de"></label>'
            . '<button type="submit">Speichern</button></form>'
            . '<p class="hinweis">Bei Fernschachpartien bekommst du eine E-Mail, wenn dein Gegner gezogen hat, die Einladung angenommen hat oder die Partie endet. '
            . 'Die Adresse wird nur auf deinem Webspace gespeichert.</p>'
            . '<form method="post" class="inline">' . $csrf . '<input type="hidden" name="action" value="testmail"><button class="leise" type="submit">Test-E-Mail senden</button></form>',
            $nav, "$self?p=einstellungen");
        exit;

    case 'anmeldung':
        $devices = Auth::rememberedDevices();
        Layout::page('Anmeldung',
            '<h2>Passwort ändern</h2>'
            . '<form method="post" class="formular schmal">' . $csrf . '<input type="hidden" name="action" value="password">'
            . '<label>Bisheriges Passwort<input type="password" name="old" required autocomplete="current-password"></label>'
            . '<label>Neues Passwort (mind. 10 Zeichen)<input type="password" name="new" minlength="10" required autocomplete="new-password"></label>'
            . '<label>Neues Passwort wiederholen<input type="password" name="new2" minlength="10" required autocomplete="new-password"></label>'
            . '<button type="submit">Ändern</button></form>'
            . '<p class="hinweis">Nach dem Ändern werden alle anderen Geräte abgemeldet.</p>'
            . '<h2>Überall abmelden</h2>'
            . '<p>„Angemeldet bleiben“ ist auf <strong>' . $devices . '</strong> ' . ($devices === 1 ? 'Gerät' : 'Geräten')
            . ' aktiv (gilt jeweils ' . Auth::REMEMBER_DAYS . ' Tage ab der Anmeldung).</p>'
            . '<form method="post" class="inline" onsubmit="return confirm(\'Auf allen Geräten abmelden, auch auf diesem?\')">' . $csrf
            . '<input type="hidden" name="action" value="logout_all"><button type="submit">Überall abmelden</button></form>'
            . '<p class="hinweis">Beendet alle Sitzungen auf allen Geräten, auch diese. Danach musst du dich überall neu anmelden.</p>',
            $nav, "$self?p=anmeldung");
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
        Layout::page('Übersicht', $body, $nav, $home);
        exit;
}
