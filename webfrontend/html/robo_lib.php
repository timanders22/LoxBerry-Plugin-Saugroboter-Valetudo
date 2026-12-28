<?php
/**
 * Saugroboter (Valetudo) - gemeinsame Bibliothek
 *
 * Fasst die Valetudo-Schnittstellen zu EINER Abfrage zusammen und liefert an
 * Loxone fertige Zahlenwerte - insbesondere einen numerischen Statuscode statt
 * der bisherigen Buchstaben-Bastelei. Zusaetzlich Steuerbefehle als einfache
 * GET-Aufrufe (Valetudo verlangt sonst PUT mit JSON-Rumpf).
 *
 * Keine persoenlichen Daten im Code - alles kommt aus der lokalen Konfiguration.
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 *
 * ==================================================================
 * WOHER DIE SCHNITTSTELLENANGABEN STAMMEN (26.08.2026)
 * ==================================================================
 *
 * Bis 1.0.14 stammten sie aus zweiter Hand. Zwei Befehle haben deshalb NIE
 * funktioniert, ohne dass es jemand gemerkt haette:
 *
 *   ?cmd=fan   PUT .../FanSpeedControlCapability {"name":..}   -> HTTP 404
 *   ?cmd=goto  PUT .../GoToLocationCapability {"goToLocationId":..} -> HTTP 400
 *
 * Fuer 1.1.0 ist der Quelltext von Hypfer/Valetudo (Zweig master, 678 Dateien)
 * gelesen worden. Die Routen stehen in
 *   backend/lib/webserver/CapabilitiesRouter.js   (welche Faehigkeit welchen
 *                                                  Router bekommt)
 *   backend/lib/webserver/capabilityRouters/*.js  (die Routen selbst)
 * die Datengestalt in
 *   backend/lib/entities/state/attributes/*.js
 *   backend/lib/entities/core/ValetudoConsumable.js
 *
 * Jede Angabe in dieser Datei, die mit "Valetudo:" beginnt, ist dort belegt.
 * Was NICHT belegt ist: das Verhalten an einem echten Geraet. Zum Zeitpunkt
 * des Umbaus stand keines zur Verfuegung.
 * ==================================================================
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
date_default_timezone_set('Europe/Berlin');


/* Gemeinsame Sprachausgabe (Abschrift von Werkzeuge/gemeinsam/sprachausgabe.php,
 * Nr. 36 b; seit 1.1.15 Stufe 2 mit Modul 1.1.1; seit 1.1.25 Stamm 1.2.1 mit weiteren Ausgabezielen, ro_mit_zielen(),
 * Welle Mehrfach-Ziele). Liegt neben dieser Datei; sie legt
 * beim Einbinden nur Funktionen an und schuetzt sich selbst gegen doppeltes Laden. */
require_once __DIR__ . '/sprachausgabe.php';
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 1.1.46)
/* 1.1.39: das gemeinsame Sicherungsmodul (Abschrift der Stammfassung Werkzeuge/gemeinsam/sicherung.php). */
require_once __DIR__ . '/sicherung.php';
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 1.1.46, Regeln/07)
require_once __DIR__ . '/uhrabgleich.php';   // gemeinsames Uhrmodul (Frage 95), Abschrift von Werkzeuge/gemeinsam/uhrabgleich.php
require_once __DIR__ . '/gesund.php';


/* Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen.
 *
 * Vom eigenen Ablageort aufwaerts, bis ein Verzeichnis gefunden ist, das
 * config/plugins, data/plugins UND config/system/general.json traegt. Das
 * trifft die uebliche Installation genauso wie eine an einem anderen Ort -
 * und es trifft auch den Fall, dass das Plugin noch als entpacktes Archiv
 * daliegt (dann findet es nichts und gibt einen Leerstring zurueck, was der
 * Aufrufer ohnehin abfangen muss).
 *
 * general.json ist die entscheidende Bedingung. Bis 1.1.9 genuegten
 * config/plugins und webfrontend - genau diese Ordner hinterlaesst ein
 * Pruefstand auf einem Arbeitsrechner (Regeln/06, Raumklima-Vorfall). In WSL
 * gemessen (Pruefung-Saugroboter-Valetudo-1.1.10, Faelle H1 und H2): in einem
 * fremden Baum ohne general.json nahm diese Bibliothek den Baum als Wurzel,
 * und bin/cron.php schrieb dort hinein.
 *
 * Der Name traegt kein Plugin-Kuerzel und ist deshalb abgesichert: zwei
 * Bibliotheken landen nie im selben Prozess, aber die Pruefung kostet nichts.
 */
if (!function_exists('lb_wurzel_ermitteln')) {
    function lb_wurzel_ermitteln()
    {
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($d . '/config/plugins') && is_dir($d . '/data/plugins')
                && is_file($d . '/config/system/general.json')) {
                return $d;
            }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

/* Die Wurzel in der Reihenfolge der Hausregel: erst die Umgebung, dann die
 * Suche - und danach nichts mehr.
 *
 * Ein gesetztes LBHOMEDIR gilt mit config/plugins UND data/plugins darunter -
 * general.json wird hier nicht verlangt, damit die Attrappen der
 * Pruefwerkzeuge (Werkzeuge/lb) weiter tragen. Rueckgabe '' heisst "keine
 * Wurzel"; jeder Aufrufer muss das abfangen. Bauart awm_lbhome() aus
 * AWM-Abfuhr 1.4.13. */
function ro_lbhome()
{
    $h = getenv('LBHOMEDIR');
    if ($h && is_dir($h . '/config/plugins') && is_dir($h . '/data/plugins')) {
        return rtrim($h, '/');
    }
    return lb_wurzel_ermitteln();
}

/**
 * Der Plugin-Ordner - an EINER Stelle ermittelt.
 *
 * Bis 1.0.14 taten das drei Stellen auf drei verschiedene Weisen:
 *   ro_paths()       basename(__DIR__)              richtig
 *   ro_vorlage()     basename(dirname(__DIR__, 1))  ergibt installiert "plugins"
 *   ro_vo_vorlage()  fester Rueckfall 'saugrobo'    trifft die Zweitinstallation nicht
 *
 * Gemessen mit einem nachgebauten Installationsbaum und ohne gesetztes
 * LBPPLUGINDIR erzeugte die zweite Form die Adresse
 *     http://<host>/plugins/plugins/robo.php
 * also eine Adresse, die es nicht gibt.
 *
 * Diese Datei liegt IMMER im Plugin-Ordner (webfrontend/html/plugins/<ordner>/),
 * ihr eigener Ablageort ist also die verlaessliche Auskunft. Der feste Name
 * greift nur dort, wo der ermittelte NACHWEISLICH kein Plugin-Ordner sein kann:
 * aus dem ausgepackten Archiv heraus heisst der Ordner "html".
 */
function ro_plugin_ordner()
{
    $pd = getenv('LBPPLUGINDIR');
    if (!$pd) { $pd = basename(__DIR__); }
    if ($pd === '' || $pd === '.' || $pd === '/' || $pd === 'html'
        || $pd === 'htmlauth' || $pd === 'plugins' || $pd === 'webfrontend') {
        $pd = 'saugrobo';
    }
    return $pd;
}

/**
 * Die Pfade - der Anlage, oder im Archivmodus die Ersatzpfade.
 *
 * Die Pfade DER ANLAGE gelten nur, wenn diese Bibliothek dort installiert
 * liegt (<Wurzel>/webfrontend/html/plugins/<ordner>, physisch verglichen)
 * oder der Aufrufer Wurzel UND Ordner ausdruecklich nennt ($LBHOMEDIR und
 * $LBPPLUGINDIR - so arbeiten die Pruefwerkzeuge mit ihrer Attrappe, und so
 * ruft die Deinstallation bin/cron.php). Sonst ist das ein ausgepacktes
 * Archiv oder ein Pruefordner, und es gelten die Ersatzpfade im Temp-Ordner.
 *
 * Bis 1.1.9 nahm ein Archiv unterhalb einer echten Wurzel diese Wurzel und
 * den festen Namen 'saugrobo' - Konfiguration, Daten, Protokoll und
 * Zwischenspeicher der Anlage; mit $LBHOMEDIR allein, wie es am Geraet in
 * /etc/environment steht, ebenso. Und ohne Wurzel lagen Konfiguration und
 * Zweitschrift im Archiv selbst - aus /webfrontend/html also ab der
 * Laufwerkswurzel, //config/robo.json (in WSL gemessen,
 * Pruefung-Saugroboter-Valetudo-1.1.10, Faelle B1, B2, B6, B7, B11, C10).
 * Bauart awm_paths() aus AWM-Abfuhr 1.4.13.
 *
 * Der Ordnername wird ERMITTELT, nicht geraten (ro_plugin_ordner()). Bis
 * 1.0.3 stand hier ein Rueckfall auf "saugrobo", sobald config/plugins/
 * <ordner> noch fehlte; eine Zweitinstallation (saugrobo_01) schrieb dann in
 * die Konfiguration der ersten.
 */
function ro_paths() {
    $lb = ro_lbhome();
    $pd = ro_plugin_ordner();
    $gefunden = $lb;
    if ($lb !== '') {
        $soll = @realpath($lb . '/webfrontend/html/plugins/' . basename(__DIR__));
        $ist = @realpath(__DIR__);
        $installiert = ($soll !== false && $ist !== false && $soll === $ist);
        $lbp = (string) getenv('LBPPLUGINDIR');
        $ausdruecklich = ($lbp !== '' && $pd === $lbp && $lb === rtrim((string) getenv('LBHOMEDIR'), '/'));
        if (!$installiert && !$ausdruecklich) { $lb = ''; }
    }
    if ($lb !== '') {
        return array('config' => $lb . '/config/plugins/' . $pd . '/robo.json',
                     'backup' => $lb . '/config/plugins/' . $pd . '.backup.json',
                     'log' => $lb . '/log/plugins/' . $pd . '/robo.log',
                     'datadir' => $lb . '/data/plugins/' . $pd,
                     // Der Zwischenspeicher traegt den ERMITTELTEN Ordnernamen.
                     // Bis 1.0.14 stand hier fest '/tmp/saugrobo'; zwei
                     // Installationen teilten sich damit die Sperrdatei des
                     // Crons - dann laeuft je Minute nur EINER der beiden
                     // Durchgaenge -, dazu state_N.json, ev_N.json, stumm_N,
                     // ann_N und ptest.
                     //
                     // Die Sperrdatei ist hier bewusst UMSCHRIEBEN und nicht
                     // beim Namen genannt: attrappe_pruefen.py sucht die
                     // SDK-Namen mit einem Nicht-Wortzeichen davor und einer
                     // offenen Klammer dahinter. Der Dateiname der Sperre,
                     // gefolgt von einer Klammer, traf dieses Muster fuer den
                     // LoxBerry-Namen "lock" - in einem KOMMENTAR. Ein
                     // Fliesstext, der ein Pruefwerkzeug anschlagen laesst, ist
                     // kein Befund, kostet beim naechsten Mal aber wieder eine
                     // halbe Stunde. Die Vorlage warnt davor; ich bin beim
                     // Erklaeren der Falle prompt ein zweites Mal hineingelaufen.
                     'tmp' => '/tmp/' . $pd,
                     'plugin' => $pd, 'lbhome' => $lb,
                     'general' => $lb . '/config/system/general.json',
                     'archiv' => '');
    }
    /* Keine Wurzel (Entwicklung, Pruefstand, fremder Baum) oder Archivmodus:
     * die Ersatzpfade unter dem Temp-Ordner, unter einem EIGENEN Namen - nie
     * ein Pfad der Anlage, nie einer ab der Laufwerkswurzel und nie der
     * Zwischenspeicher /tmp/<ordner> der Anlage. bin/cron.php steigt in
     * beiden Faellen vorher aus (ro_keine_wurzel_abbruch()); MQTT verlangt
     * eine Wurzel. */
    $tmp = sys_get_temp_dir() . '/saugrobo-archiv';
    return array('config' => $tmp . '/robo.json',
                 'backup' => $tmp . '/robo.backup.json',
                 'log' => $tmp . '/robo.log',
                 'datadir' => $tmp . '/data',
                 'tmp' => $tmp,
                 'plugin' => $pd, 'lbhome' => '', 'general' => '',
                 // Die gefundene Wurzel, wenn diese Datei NICHT darin
                 // installiert liegt (Archivmodus) - fuer die Meldung.
                 'archiv' => $gefunden);
}

/* Fuer bin/cron.php: ohne Wurzel (oder aus einem ausgepackten Archiv) nichts
 * tun, eine Meldung auf stderr, Rueckgabewert 1. Steht dort VOR der Sperre,
 * denn schon die legt eine Datei an. Bis 1.1.9 lief bin/cron.php aus einem
 * Archiv unter einer echten Wurzel mit Konfiguration, Zwischenspeicher und
 * Protokoll der Anlage, fragte den Roboter und sandte MQTT (in WSL gemessen,
 * Pruefung-Saugroboter-Valetudo-1.1.10, Faelle B6, B7, H2). Bauart
 * awm_keine_wurzel_abbruch() aus AWM-Abfuhr 1.4.13. */
function ro_keine_wurzel_abbruch($programm)
{
    $p = ro_paths();
    if ($p['lbhome'] !== '') { return; }
    if ($p['archiv'] !== '') {
        fwrite(STDERR, $programm . ': Diese Datei liegt nicht in der Installation unter '
            . $p['archiv'] . "\n"
            . '(ausgepacktes Archiv oder Pruefordner). Damit nichts in die Anlage kommt,' . "\n"
            . 'wurde nichts abgefragt, nichts gesendet und nichts geschrieben.' . "\n"
            . 'Abhilfe: das Programm aus ' . $p['archiv'] . '/bin/plugins/<ordner>' . "\n"
            . 'aufrufen oder LBHOMEDIR und LBPPLUGINDIR ausdruecklich setzen.' . "\n");
        exit(1);
    }
    fwrite(STDERR, $programm . ': Es wurde kein LoxBerry-Wurzelverzeichnis gefunden.' . "\n"
        . '$LBHOMEDIR ist nicht gesetzt, und oberhalb von ' . __DIR__ . ' traegt kein' . "\n"
        . 'Verzeichnis config/plugins, data/plugins und config/system/general.json.' . "\n"
        . 'Es wurde nichts abgefragt, nichts gesendet und nichts geschrieben.' . "\n");
    exit(1);
}

function ro_vorgaben()
{
    /* Die Vorgaben stehen an EINER abrufbaren Stelle. Die Sicherung
     * braucht die Schluesselliste, um Fremdes zu erkennen - ohne sie
     * koennte sie nur alles durchwinken. */
    return array(
    'robots' => array(),         // [{nr, name, ip, port, user, pass, typ, token}] - typ/token seit 1.1.23 (fehlt -> valetudo/'')
    'cache_sec' => 20,           // Status-Cache (schuetzt den Roboter)
    'warn_hours' => 10,          // Warnschwelle Verbrauchsmaterial in Stunden
    'warn_prozent' => 10,        // Warnschwelle fuer Teile, die Prozent melden
    'mqtt_enabled' => 1,         // Gruppe 2 (1.1.22, E1): ab Werk an - nur fuer neue Installationen (ro_config())
    'mqtt_topic' => 'saugrobo',
    'befehle_mqtt_ein' => 0,     // Befehlsbruecke: "Befehle ueber MQTT annehmen", ab Werk aus
    'befehle_mqtt_steuern' => 0, // zweiter Haken: "Eingreifende Befehle ueber MQTT annehmen", ab Werk aus (E4)
    'notify' => array(),
    'tts' => array(),
    'meldung' => meld_vorgaben(ro_meld_anlaesse(), ro_meld_haken_vorgabe()),     // 1.1.46: Meldungen an SignalBot, ab Werk aus
    'schaubild' => schaubild_vorgaben(),
    'aktionstoken' => '',        // schuetzt ?cmd= (unangemeldeter Endpunkt)
    'endpunkt_ein' => 0,         // Gruppe 28 (1.1.23, E-E12): HTTP-Lesezweig fuer Loxone; Neuinstallation aus, Update an (ro_config())
    'auto' => ro_auto_vorgaben(), // 1.1.31: "Automatisch saugen, wenn alle weg sind" - ab Werk fuer keinen Roboter an
    /* 1.1.33: die beiden Schluessel des Sprachmoduls (Regeln "Wann gesprochen wird", Herkunft uebernommener Sprechtoken).
     * Bis 1.1.32 fehlten sie hier: das Formular und ro_ansage_token_pflegen() schrieben sie in robo.json, ro_cfg_lage()
     * nannte sie "fremd", und Healthcheck und Reiter Test meldeten Rot (am Geraet gemessen 07.11.2026: status 3,
     * fremd = ansage_token_herkunft). Dazu ging ansage_regeln nicht in die Sicherung. Bauart Pumpenwacht 1.0.16. */
    'ansage_regeln' => ansage_regeln_vorgaben(),
    'ansage_token_herkunft' => array(),
);
}

/**
 * Darf in diesem Prozess ueberhaupt etwas angelegt werden?
 *
 * BIS 1.1.3 WAR DAS EIN PARAMETER, UND DAS HAT NICHT GETRAGEN.
 * ro_config($erzeugen = false) stand nur in ro_token_lage(). Der LESEWEG des
 * unangemeldeten Endpunkts - also der Weg, den Loxone bei jeder Abfrage geht -
 * laeuft ueber ro_state() -> ro_config() mit der Vorgabe true. Gemessen am
 * 04.09.2026 in einer nachgebauten Installationslage: Konfigordner geloescht,
 * ein Aufruf von robo.php OHNE Parameter und OHNE Token, danach lag
 * config/plugins/<ordner>/robo.json wieder da, aus der Zweitschrift.
 *
 * Ein Parameter, den man an jeder Aufrufstelle durchreichen muss, wird beim
 * naechsten Ausbau wieder an einer vergessen. Deshalb jetzt ein Schalter fuer
 * den ganzen Prozess: robo.php setzt ihn einmal am Kopf, und ro_config()
 * achtet ihn, gleichgueltig wer sie ruft.
 */
/**
 * Der zuerst gesehene Zustand der Konfiguration - und nur der.
 *
 * Ein geheilter Schaden ist kein Nicht-Schaden. Die Selbstheilung laeuft beim
 * ERSTEN Aufruf der Lesefunktion; die Pruefzeile im Reiter Test ruft sie
 * spaeter ein zweites Mal und saehe dann eine heile Datei. Der Bediener
 * erfuehre nie, dass etwas war. Deshalb wird der erste Befund fuer die Dauer
 * des Prozesses festgehalten und von einem spaeteren "ok" NICHT ueberschrieben.
 *
 * Moegliche Zustaende: ok, fehlt, leer, kaputt, aus der Zweitschrift.
 */
function ro_cfg_zustand($setzen = null)
{
    static $zustand = 'ok';
    static $fest = false;
    if ($setzen !== null && !$fest) {
        $zustand = (string) $setzen;
        if ($setzen !== 'ok') { $fest = true; }
    }
    return $zustand;
}

function ro_config_erzeugen_erlauben($wert = null)
{
    static $erlaubt = true;
    if ($wert !== null) { $erlaubt = (bool) $wert; }
    return $erlaubt;
}

/**
 * Die Konfiguration lesen.
 *
 * $erzeugen = false schaltet die Wiederherstellung aus der Sicherungskopie ab.
 * Der UNANGEMELDETE Endpunkt ruft sie so: gemessen am 26.08.2026 legte eine
 * einzige tokenlose Anfrage ?cmd=start den Konfigordner samt robo.json an,
 * weil ro_token_ok() ro_config() ruft und das die Datei wiederherstellte.
 * REGELN_2: "Der unangemeldete Endpunkt darf nichts schreiben."
 */
function ro_config($erzeugen = true) {
    $p = ro_paths();
    $erzeugen = $erzeugen && ro_config_erzeugen_erlauben();
    $roh = is_file($p['config']) ? trim((string) @file_get_contents($p['config'])) : '';

    /* DREI LAGEN, DIE AUSEINANDERGEHALTEN GEHOEREN.
     *
     *   Datei fehlt        Neuinstallation         - ein Token darf entstehen
     *   Datei leer oder {} Aktualisierungsfall     - ein Token darf entstehen
     *   ungueltiges JSON   BESCHAEDIGT             - Fehler, kein leerer Zustand
     *
     * Bis 1.1.3 fielen alle drei zusammen: json_decode(...) ?: array() machte
     * aus einer abgeschnittenen Datei stillschweigend eine leere. Gemessen am
     * 04.09.2026 unter 7.4 UND 8.4, mit Kontrollfall: eine beschaedigte
     * robo.json plus EIN Oeffnen der Oberflaeche ersetzte Roboterliste,
     * MQTT-Praefix und Aktionstoken durch Werkseinstellungen - in der
     * Konfiguration UND in der Zweitschrift. Keine .kaputt-Datei, keine
     * Protokollzeile. Die einzige Rettungskopie war damit ueberschrieben, und
     * jede im Miniserver eingetragene Adresse lief auf 403.
     */
    $lage = 'ok';
    $daten = null;
    if (in_array($roh, array('', '{}', '[]'), true)) {
        /* "{}" gilt ausdruecklich als LEER, nicht als gueltige Konfiguration.
         * json_decode('{}') liefert ein Feld und faellt deshalb nicht in den
         * kaputt-Zweig - ohne diese Zeile wuerde eine Anlage, deren
         * Konfiguration der Installer gerade auf "{}" gesetzt hat, ein NEUES
         * Aktionstoken bekommen, waehrend die gute Zweitschrift danebenliegt.
         * postinstall.sh behandelt denselben Fall genauso. */
        $daten = array();
        $lage = is_file($p['config']) ? 'leer' : 'fehlt';
    } else {
        $daten = json_decode($roh, true);
        if (!is_array($daten)) { $lage = 'kaputt'; $daten = null; }
    }

    /* Gruppe 28 (1.1.23, S12; Entscheidung 1): die .kaputt-Abschrift und ihre Protokollzeile NUR mit $erzeugen - der
     * unangemeldete Endpunkt und die Befehlsbruecke schreiben nichts (Regeln/05 :170, Prueferbericht "wer es streng
     * will"). Die Oberflaeche und der Minutenlauf legen sie beim naechsten Aufruf an. */
    if ($lage === 'kaputt' && $erzeugen) {
        /* Die beschaedigte Datei wird BEISEITEGELEGT, nicht ueberschrieben:
         * sie ist das Einzige, woraus sich hinterher noch etwas holen laesst.
         * I2 (Durchgang 01.10.2026): mit 0600 und den Rechten VOR dem Inhalt
         * (ro_write_atomic), nicht mit copy(). Beiseitegelegt wird der
         * ungekuerzte Rohinhalt, nicht der getrimmte. */
        $kaputt = $p['config'] . '.kaputt';
        if (!is_file($kaputt)) {
            $ro_kroh = @file_get_contents($p['config']);
            if (is_string($ro_kroh)) { ro_write_atomic($kaputt, $ro_kroh, 0600); }
        }
        ro_log_if_changed('cfg_kaputt', 'Die Konfiguration ist beschaedigt (kein gueltiges JSON). '
            . 'Beiseitegelegt als ' . basename($kaputt) . '.');
    }

    /* SELBSTHEILUNG NACH INHALT, NICHT NACH FORM.
     * Bis 1.1.3 hiess die Bedingung ($roh === '' || $roh === '{}'). Eine halb
     * geschriebene Datei ist weder leer noch {}, wurde also nicht geheilt -
     * und eine Zweitschrift ohne Aktionstoken wurde blind kopiert. Geprueft
     * wird jetzt, ob die Zweitschrift ueberhaupt etwas Rettbares enthaelt.
     *
     * Gruppe 28 (1.1.23, S12; Bauart aWATTar spot_config(false)): OHNE $erzeugen wird eine gueltige Zweitschrift mit
     * Aktionstoken NUR GELESEN - im Speicher verwendet, nichts geschrieben, keine Protokollzeile. Bis 1.1.22 bekam ein
     * Befehl mit richtigem Token ohne robo.json 403, bis der naechste Minutenlauf heilte (Pruefbericht p12, Fall A). */
    if (in_array($lage, array('fehlt', 'leer', 'kaputt'), true) && is_file($p['backup'])) {
        $bk = json_decode((string) @file_get_contents($p['backup']), true);
        if (is_array($bk) && isset($bk['aktionstoken']) && trim((string) $bk['aktionstoken']) !== '') {
            if (!$erzeugen) {
                $daten = $bk;
            } else {
                if (!is_dir(dirname($p['config']))) { @mkdir(dirname($p['config']), 0775, true); }
                if (ro_write_atomic($p['config'], json_encode($bk, JSON_PRETTY_PRINT
                        | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0600)) {
                    $daten = $bk;
                    ro_log_if_changed('cfg_geheilt', 'Konfiguration aus der Zweitschrift wiederhergestellt ('
                        . $lage . ').');
                    $lage = 'aus der Zweitschrift';
                }
            }
        }
    }

    ro_cfg_zustand($lage);
    $cfg = is_array($daten) ? $daten : array();
    /* Gruppe 2 (1.1.22, Entwurf sv E1): MQTT ist ab Werk an - aber nur fuer eine NEUE Installation. Eine
     * Konfiguration mit Inhalt, die den Schluessel nicht kennt, stammt aus einer Fassung, in der MQTT ab Werk aus
     * war: sie behaelt "aus". Leer oder {} zaehlt wie eine neue Installation (Bauart Abfuhrkalender 1.4.25). */
    if ($cfg && !array_key_exists('mqtt_enabled', $cfg)) { $cfg['mqtt_enabled'] = 0; }
    /* Gruppe 28 (1.1.23, E-E12, Lese-Regel; dieselbe Bauart): eine eingerichtete Anlage ohne den Schluessel
     * endpunkt_ein stammt aus einer Fassung, in der der Lesezweig immer offen war - sie behaelt ihn (Update an).
     * Leer oder {} ist eine Neuinstallation: aus. postupgrade.sh schreibt den Wert zusaetzlich fest. */
    if ($cfg && !array_key_exists('endpunkt_ein', $cfg)) { $cfg['endpunkt_ein'] = 1; }
    $cfg += ro_vorgaben();
    if (!is_array($cfg['robots'])) { $cfg['robots'] = array(); }
    // Migration: Einzel-IP aus einer aelteren Fassung.
    // Der Altschluessel wird danach ENTFERNT. Bis 1.0.14 blieb er im Feld
    // stehen, wanderte in die Sicherungsdatei - und ro_sicherung_lesen()
    // lehnte die eigene Datei als "unbekannte Einstellung: ip" ab.
    if (!empty($cfg['ip'])) {
        if (empty($cfg['robots'])) {
            $cfg['robots'] = array(array('name' => 'Saugroboter', 'ip' => (string) $cfg['ip'], 'port' => 80));
        }
        unset($cfg['ip']);
    }
    if (!is_array($cfg['notify'])) { $cfg['notify'] = array(); }
    /* 1.1.27: nie gesetzt (Schluessel fehlt oder leerer Block aus den Vorgaben) = ab Werk EIN. Ein gespeicherter bleibt. */
    if (!is_array($cfg['tts']) || !$cfg['tts']) { $cfg['tts'] = ansage_werk_block(); }
    $cfg['notify'] += array('audio' => 1, 'push' => 0, 'fertig' => 1, 'fehler' => 1,
                            'material' => 1, 'ereignis' => 1, 'automatik' => 1);
    /* 1.1.31: der Block der Automatik in geltender Form - eine Konfiguration aus 1.1.30 kennt ihn nicht (Vorgabe: fuer
     * keinen Roboter an), eine teilweise bekommt die fehlenden Eintraege. */
    $cfg['auto'] = ro_auto_einst($cfg['auto']);
    /* Nr. 36 b, Stufe 2 (1.1.15): die Vorgaben des Blocks tts kommen aus der gemeinsamen
     * Sprachausgabe - dieselben Werte wie bis 1.1.14 (ab Werk unveraendert: Music Server ohne
     * IP; eingeschaltet wird mit dem Haken notify.audio), seit Modul 1.1.x dazu sonos_zone und
     * sonos_laut. Vorhandene Werte bleiben; die Sprechtoken sind Geheimnisse (nie in der Seite,
     * nie in der Sicherung). */
    list($cfg['tts']) = ansage_vervollstaendigen($cfg['tts'], 'musicserver');
    return $cfg;
}

/**
 * Die eingerichteten Roboter, nach ihrer GERAETENUMMER.
 *
 * BIS 1.1.3 WAR DIE NUMMER EINE AUFZAEHLUNG, UND DAS IST KEINE ADRESSE.
 * Gemessen am 04.09.2026: Konfiguration mit zwei Robotern, die Adresse des
 * ersten geleert - danach lieferte &dev=1 den ZWEITEN Roboter, mit dessen
 * Namen, und &dev=2 meldete OK=0;CODE=8 fuer ein Geraet, das da ist. An der
 * Nummer haengen der virtuelle Eingang, das MQTT-Thema und die
 * Endpunktadresse; sie darf nicht wandern.
 *
 * Seit 1.1.4 traegt jede Zeile ihre Nummer selbst ($r['nr']). FEHLT SIE,
 * GILT DIE BISHERIGE ZAEHLUNG - das ist der Aktualisierungsfall, und eine
 * bestehende Anlage darf durch das Update keine andere Zuordnung bekommen.
 * Beim naechsten Speichern wird die Nummer festgeschrieben.
 */
function ro_robots() {
    return ro_robots_aus(ro_config());
}

/** Dieselbe Liste aus einer gegebenen Konfiguration - M3 vergleicht damit
 *  den Stand vor und nach dem Speichern. */
function ro_robots_aus($cfg) {
    $out = array(); $n = 0;
    if (!is_array($cfg) || !isset($cfg['robots']) || !is_array($cfg['robots'])) { return $out; }
    foreach ((array) $cfg['robots'] as $r) {
        $r = (array) $r;
        if (trim((string) (isset($r['ip']) ? $r['ip'] : '')) === '') { continue; }
        $n++;
        // Die eigene Nummer sticht die Zaehlung; eine belegte oder unsinnige
        // Nummer faellt auf die Zaehlung zurueck, damit nie eine Zeile verschwindet.
        $nr = isset($r['nr']) ? (int) $r['nr'] : 0;
        /* Nachbau 27.10.: Nummern 1 bis RO_ROBOTER_MAX (die Bruecke kennt {nr} 2-5); laeuft die Zaehlung darueber,
         * nimmt die Zeile die erste freie Nummer. Mehr als RO_ROBOTER_MAX Zeilen (nur von Hand) bleiben aussen vor -
         * die Pruefung der Konfiguration nennt sie. */
        if (count($out) >= RO_ROBOTER_MAX) { break; }
        if ($nr < 1 || $nr > RO_ROBOTER_MAX || isset($out[$nr])) { $nr = $n; }
        while (isset($out[$nr])) { $nr++; }
        if ($nr > RO_ROBOTER_MAX) { $nr = 1; while (isset($out[$nr])) { $nr++; } }
        /* Gruppe 28 (1.1.23, E-E1): der Geraetetyp der Zeile - fehlt er (jede Zeile bis 1.1.22) oder ist er unbekannt,
         * gilt Valetudo. Beim Xiaomi-Treiber ist der Port fest 54321 (miIO); der gespeicherte Port bleibt in der
         * Datei unberuehrt. Der Token (32 Hex, klein) steht nur hier und in der Sicherung - nie in Seite oder Protokoll. */
        $typ = (isset($r['typ']) && is_string($r['typ']) && in_array($r['typ'], ro_robot_typen(), true)) ? $r['typ'] : 'valetudo';
        $out[$nr] = array('nr' => $nr,
                         'name' => trim((string) (isset($r['name']) ? $r['name'] : '')) !== '' ? trim((string) $r['name']) : ('Saugroboter ' . $nr),
                         'ip' => trim((string) $r['ip']),
                         'port' => $typ === 'miot' ? RO_MIIO_PORT : max(1, min(65535, (int) (isset($r['port']) ? $r['port'] : 80))),
                         // Valetudo kann eine Anmeldung verlangen (express-basic-auth,
                         // einzustellen unter /api/v2/valetudo/config/interfaces/http/auth/basic).
                         // Bis 1.0.14 gab es dafuer kein Feld: wer sie einschaltete,
                         // sah den Roboter als "nicht erreichbar".
                         'user' => trim((string) (isset($r['user']) ? $r['user'] : '')),
                         'pass' => (string) (isset($r['pass']) ? $r['pass'] : ''),
                         'typ' => $typ,
                         'token' => (isset($r['token']) && is_string($r['token'])) ? strtolower(trim($r['token'])) : '');
    }
    return $out;
}
function ro_robot($n) {
    $r = ro_robots(); $n = max(1, (int) $n);
    return isset($r[$n]) ? $r[$n] : null;
}

/**
 * Zufallstoken fuer die schaltenden Aufrufe (?cmd=).
 *
 * Der Endpunkt liegt im unangemeldeten Bereich, damit Loxone ihn ohne
 * Zugangsdaten erreicht. Ohne Token koennte jedes Geraet im Netz den
 * Roboter fernsteuern.
 */
function ro_token_erzeugen($laenge = 24) {
    $zeichen = 'abcdefghijkmnpqrstuvwxyz23456789';
    $t = '';
    for ($i = 0; $i < $laenge; $i++) {
        $t .= $zeichen[random_int(0, strlen($zeichen) - 1)];
    }
    return $t;
}

/* ==================================================================
 * Wachposten gegen fremde Absender
 * ==================================================================
 *
 * htmlauth/ schuetzt gegen den unangemeldeten Aufruf, NICHT dagegen, dass
 * der Browser eines ANGEMELDETEN Bedieners ein Formular abschickt, das auf
 * einer fremden Seite steht: die Anmeldung schickt er automatisch mit.
 *
 * Bis 1.0.14 gab es hier gar nichts. Ein fremdes Formular genuegte, um mit
 * "token_neu" saemtliche Loxone-Adressen unbrauchbar zu machen oder mit
 * "ro_zurueck" die ganze Konfiguration zu ersetzen.
 *
 * Das Merkmal wird aus dem Aktionstoken ABGELEITET, nicht zusaetzlich
 * gespeichert - es lebt damit genau so lange wie das Token und gehoert
 * ausdruecklich NICHT in die Sicherungsdatei.
 * ================================================================== */
function ro_formtoken($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $grund = isset($cfg['aktionstoken']) ? (string) $cfg['aktionstoken'] : '';
    if ($grund === '') { return ''; }
    return hash_hmac('sha256', 'formular-v1', $grund);
}
function ro_formtoken_ok($cfg = null)
{
    $soll = ro_formtoken($cfg);
    $ist = isset($_POST['fmt']) && is_string($_POST['fmt']) ? (string) $_POST['fmt'] : '';
    return ($soll !== '' && hash_equals($soll, $ist));
}

function ro_tmpdir() { $p = ro_paths(); if (!is_dir($p['tmp'])) { @mkdir($p['tmp'], 0775, true); } return $p['tmp']; }
function ro_datadir() { $p = ro_paths(); if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); } return $p['datadir']; }

function ro_log($msg) {
    $p = ro_paths(); $f = $p['log'];
    if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
    clearstatcache(true, $f);
    if (is_file($f) && filesize($f) > 512000) {
        // Auch das Kuerzen unteilbar: sonst liest die Oberflaeche gerade
        // dieselbe Datei fuer den Reiter Protokoll.
        ro_write_atomic($f, implode("\n", ro_log_tail($f, 200)) . "\n");
    }
    // Zeilenumbrueche im Text wuerden im Protokoll einen zweiten, echt
    // aussehenden Eintrag erzeugen. Gemessen am 26.08.2026 mit
    // ?cmd=fan&p=max%0A[2026-01-01 00:00:00] Befehl "home" ... - der
    // erfundene Eintrag stand danach im Reiter Protokoll.
    $msg = str_replace(array("\r\n", "\r", "\n"), ' ', (string) $msg);
    @file_put_contents($f, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
}
function ro_log_if_changed($key, $line) {
    $f = ro_tmpdir() . '/last_' . $key . '.txt';
    $prev = is_file($f) ? (string) file_get_contents($f) : '';
    if ($line !== $prev) { ro_log($key . ': ' . $line); @file_put_contents($f, $line); }
}

/* ---------------- HTTP ---------------- */

/* ==================================================================
 * Zeitgrenzen - und warum ein stummer Roboter gemerkt wird
 * ==================================================================
 *
 * ro_state() holt mehrere Dinge nacheinander. Bis 1.0.2 wartete jeder dieser
 * Abrufe 6 Sekunden. Nachgemessen gegen ein Gegenstueck, das die Verbindung
 * annimmt und dann schweigt (der schlimmste Fall - ein abgeschaltetes Geraet
 * weist die Verbindung sofort ab und kostet nichts):
 *
 *     ein einzelner ro_get()          6,0 s
 *     ro_state() (vier Abrufe)       24,0 s
 *     robo.php - was Loxone sieht    24,1 s
 *     ro_events_check(), 2 Roboter   48,1 s
 *
 * Die 24,1 Sekunden in robo.php sind der eigentliche Schaden: Ein
 * Loxone-Miniserver bricht einen virtuellen HTTP-Eingang nach wenigen
 * Sekunden ab - er bekommt gar nichts, waehrend auf dem LoxBerry ein
 * Arbeiter blockiert ist.
 *
 * Drei Aenderungen (1.0.3):
 *   1. Zeitgrenze 6 -> 2 Sekunden. Valetudo antwortet im eigenen Netz in
 *      Millisekunden; wer zwei Sekunden braucht, ist nicht da.
 *   2. Nach einem gescheiterten ERSTEN Abruf werden die uebrigen gar
 *      nicht mehr versucht.
 *   3. Ein Merker "antwortet gerade nicht". Solange er steht, kehrt ro_get()
 *      sofort zurueck, statt erneut zu warten.
 *
 * Nachgetragen 1.1.0: ro_segments() rief ro_get() OHNE $dev auf - damit griff
 * der Merker dort nicht, und einen Zwischenspeicher gab es fuer die Raumliste
 * gar nicht. Gemessen kostete ?json=1 dadurch JEDES MAL 2,1 s, ohne Token und
 * ohne Ende wiederholbar; mit &dev=2 waren es 4,2 s.
 * ================================================================== */

/** Wie lange ein stummer Roboter als stumm gilt, in Sekunden. */
define('RO_STUMM_SEK', 60);

function ro_stumm($dev) {
    $f = ro_tmpdir() . '/stumm_' . (int) $dev;
    return (is_file($f) && time() - filemtime($f) < RO_STUMM_SEK) ? 1 : 0;
}
function ro_stumm_setzen($dev) { @touch(ro_tmpdir() . '/stumm_' . (int) $dev); }
function ro_stumm_loeschen($dev) { @unlink(ro_tmpdir() . '/stumm_' . (int) $dev); }

/**
 * Eine Datei unteilbar schreiben: Nebendatei, dann umbenennen.
 *
 * Der Cron schreibt den Zwischenspeicher, waehrend Loxone ueber robo.php
 * liest. file_put_contents kuerzt die Datei zuerst auf null - der Leser
 * bekommt dann eine halbe oder leere Datei und damit kaputtes JSON.
 * rename() ist innerhalb eines Dateisystems unteilbar.
 *
 * Die Rechte werden VOR dem Inhalt gesetzt (REGELN_2, "Rechte gehoeren an das
 * Anlegen, nicht hinterher"): zwischen Anlegen und chmod stand die Datei sonst
 * kurz mit der Vorgabe der umask da - und in robo.json steht das Aktionstoken.
 */
function ro_write_atomic($datei, $inhalt, $rechte = 0600) {
    if ($inhalt === false || $inhalt === null) { return false; }
    $inhalt = (string) $inhalt;
    $ordner = dirname($datei);
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) { return false; }
    $tmp = $datei . '.' . getmypid() . '.' . mt_rand(1000, 9999) . '.tmp';
    $fp = @fopen($tmp, 'wb');
    if ($fp === false) { return false; }
    @chmod($tmp, $rechte);
    $n = @fwrite($fp, $inhalt);
    @fclose($fp);
    if ($n !== strlen($inhalt)) { @unlink($tmp); return false; }
    if (!@rename($tmp, $datei)) { @unlink($tmp); return false; }
    return true;
}
function ro_write_json($datei, $daten, $rechte = 0644) {
    $js = json_encode($daten);
    if ($js === false) { return false; }
    return ro_write_atomic($datei, $js, $rechte);
}

/**
 * Die letzten $max Zeilen einer Datei - ohne sie ganz einzulesen.
 *
 * Der oft empfohlene Weg ueber das Programm "tail" spart zwar Speicher,
 * ist aber wegen des zusaetzlichen Prozesses LANGSAMER als das, was er
 * ersetzen soll. An einer 522-kB-Datei gemessen, 200 Zeilen Ausgabe:
 *
 *     file() + array_reverse   0,8 ms   1436 KB
 *     exec("tail -n 200")      1,7 ms     34 KB
 *     rueckwaerts mit fseek    0,3 ms     34 KB
 */
function ro_log_tail($datei, $max = 200, $block = 8192) {
    $fp = @fopen($datei, 'rb');
    if (!$fp) { return array(); }
    fseek($fp, 0, SEEK_END);
    $rest = ftell($fp);
    $puffer = '';
    while ($rest > 0 && substr_count($puffer, "\n") <= $max) {
        $lese = (int) min($block, $rest);
        $rest -= $lese;
        fseek($fp, $rest, SEEK_SET);
        $puffer = fread($fp, $lese) . $puffer;
    }
    fclose($fp);
    $zeilen = preg_split('/\R/', $puffer, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($zeilen) ? array_slice($zeilen, -$max) : array();
}

/**
 * Das Protokoll fuer die Oberflaeche - BEIDE Dateien, juengste Zeile zuerst.
 *
 * Seit 1.1.4 schreibt der Minutencron seine Schalenfehler in eine eigene
 * cron.log neben robo.log: bis 1.1.3 gingen beide in dieselbe Datei, im
 * Reiter Protokoll standen zwei Formate gemischt, und eine Kuerzung durch das
 * Plugin (ab 512 kB) konnte eine Schalenmeldung mitnehmen.
 *
 * Der Reiter muss beide zeigen - sonst waere die Trennung ein Verlust: die
 * Zeile "Cron: kein PHP gefunden" ist genau die, die man sucht, wenn nichts
 * mehr ankommt.
 */
function ro_log_lesen($max = 300)
{
    $p = ro_paths();
    $zeilen = array();
    foreach (array($p['log'], dirname($p['log']) . '/cron.log') as $datei) {
        if (!is_file($datei)) { continue; }
        foreach (ro_log_tail($datei, $max) as $z) {
            if (trim($z) !== '') { $zeilen[] = $z; }
        }
    }
    /* Beide Dateien tragen den Zeitstempel im selben Format am Zeilenanfang;
     * danach laesst sich zusammenfuehren, ohne die Zeilen zu zerlegen. */
    sort($zeilen);
    $zeilen = array_slice($zeilen, -$max);
    /* Gruppe 28 (1.1.23, S21 Linienrest): dazu die Startmeldungen der Befehlsbruecke (befehle_start.log, Pfad wie
     * die Bruecke ihn bildet: log/plugins/<ordner>/). Ihre Zeilen tragen keinen Zeitstempel am Anfang - sie werden
     * mit dem Dateinamen vorangestellt und HINTEN angehaengt, nicht einsortiert. Hoechstens 50 Zeilen. */
    $bs = dirname($p['log']) . '/befehle_start.log';
    if (is_file($bs)) {
        foreach (ro_log_tail($bs, 50) as $z) {
            if (trim($z) !== '') { $zeilen[] = '[befehle_start.log] ' . $z; }
        }
    }
    return $zeilen;
}

/** Kopfzeilen fuer einen Abruf - mit Anmeldung, wenn eine eingetragen ist. */
function ro_kopfzeilen($r)
{
    $h = "Accept: application/json\r\n";
    if (is_array($r) && trim((string) (isset($r['user']) ? $r['user'] : '')) !== '') {
        $h .= 'Authorization: Basic '
            . base64_encode($r['user'] . ':' . (isset($r['pass']) ? $r['pass'] : '')) . "\r\n";
    }
    return $h;
}

/**
 * Ein GET an die Valetudo-Schnittstelle.
 *
 * $dev ist fuer den Stumm-Merker UND fuer die Anmeldung da; wird es nicht
 * uebergeben, wird nichts gemerkt (etwa beim Verbindungstest in der
 * Oberflaeche, der bewusst jedes Mal wirklich fragen soll).
 *
 * C1 (Durchgang 01.10.2026): den Merker SETZT und LOESCHT nur noch der
 * Abruf von /state ($merker = true). Bis 1.1.11 tat das jeder Abruf mit
 * $dev - eine einzige langsame Nebenabfrage (Ereignisliste, Gesamtwerte)
 * schaltete einen erreichbaren Roboter fuer 60 s auf "nicht erreichbar",
 * ueber HTTP, Cron und MQTT (in WSL gemessen, Code-Pruefer Fall E6: zwei
 * Aufrufe nach der Nebenabfrage meldeten OK=0;CODE=8 ohne einen einzigen
 * Abruf). Steht der Merker, kehren alle Abrufe weiter sofort zurueck - das
 * ist der Schutz aus 1.0.3 gegen 24 s Wartezeit.
 */
function ro_get($url, $tmo = 2, $dev = 0, $merker = false) {
    if ($dev > 0 && ro_stumm($dev)) { return false; }
    $kopf = "Accept: application/json\r\n";
    if ($dev > 0) { $kopf = ro_kopfzeilen(ro_robot($dev)); }
    $ctx = stream_context_create(array('http' => array('timeout' => $tmo, 'user_agent' => 'LoxBerry Saugroboter',
        'header' => $kopf, 'ignore_errors' => true)));
    $r = @file_get_contents($url, false, $ctx);
    if ($dev > 0 && $merker) {
        if ($r === false) { ro_stumm_setzen($dev); } else { ro_stumm_loeschen($dev); }
    }
    return $r;
}

/**
 * Ein HTTP-Abruf MIT Statuscode. Rueckgabe: array(Rumpf oder false, Code;
 * 0 = keine Antwort).
 *
 * C5 (Durchgang 01.10.2026, Bauart A): ueber fopen() und
 * stream_get_meta_data() statt ueber die Kopfzeilen-Variable von PHP. PHP 8.5
 * meldet sie schon beim Uebersetzen als ueberholt - der Minutencron schrieb
 * damit jede Minute eine Zeile nach cron.log -, und PHP 9 soll sie
 * abschaffen; dann hiesse jeder Code 0 und jeder Befehl OK=0. Bauform
 * ap_http_abruf() aus APC-UPS 1.2.17. Gezaehlt wird die LETZTE Statuszeile:
 * folgt der Aufrufer einer Umleitung, ist das die des Ziels.
 */
function ro_http($url, array $http)
{
    $ctx = stream_context_create(array('http' => $http));
    $fp = @fopen($url, 'r', false, $ctx);
    if ($fp === false) {
        return array(false, 0);
    }
    $meta = @stream_get_meta_data($fp);
    $t = @stream_get_contents($fp);
    @fclose($fp);
    $code = 0;
    $kopf = (is_array($meta) && isset($meta['wrapper_data']) && is_array($meta['wrapper_data']))
        ? $meta['wrapper_data'] : array();
    foreach ($kopf as $z) {
        if (is_string($z) && preg_match('#^HTTP/\S+\s+([0-9]{3})#', $z, $m)) {
            $code = (int) $m[1];
        }
    }
    return array($t === false ? '' : (string) $t, $code);
}
/* Befehle duerfen etwas laenger dauern als eine Abfrage - der Roboter
   quittiert erst, wenn er den Auftrag angenommen hat. Vier Sekunden reichen
   dafuer; acht waren zu grosszuegig, weil auch ein Befehl aus der
   Oberflaeche den Anwender warten laesst. */
function ro_put($url, $payload, $tmo = 4, $r = null) {
    $body = json_encode($payload);
    // json_encode liefert bei ungueltigem UTF-8 false. strlen(false) ist 0,
    // und stream_context_create nimmt 'content' => false ohne Murren - der
    // PUT ginge mit leerem Rumpf und Content-Length: 0 hinaus.
    if ($body === false) { return array(0, 'ungueltige Zeichen im Parameter'); }
    /* C5: ohne Kopfzeilen-Variable (ro_http()) und OHNE Umleitung. PHP folgt
     * einer 302 sonst mit GET und ohne Rumpf - gemessen kam der Code des
     * Ziels (204) als Erfolg zurueck, obwohl der Befehl nie ankam
     * (Code-Pruefer, t3_put.php). Eine 3xx ist jetzt ehrlich ein Fehlschlag. */
    list($antwort, $code) = ro_http($url, array(
        'method' => 'PUT', 'timeout' => $tmo, 'content' => $body, 'ignore_errors' => true,
        'follow_location' => 0,
        'header' => "Content-Type: application/json\r\nContent-Length: " . strlen($body) . "\r\n"
                  . ($r !== null ? ro_kopfzeilen($r) : '')));
    return array($code, $antwort === false ? '' : (string) $antwort);
}

/* ---------------- Statusabfrage ---------------- */

/** Valetudo-Statustext -> Zahl fuer Loxone.
 *  Valetudo: StatusStateAttribute.VALUE - acht Werte, alle abgedeckt. */
function ro_state_code($txt) {
    switch (strtolower((string) $txt)) {
        case 'docked': return 0;
        case 'idle': return 1;
        case 'cleaning': return 2;
        case 'paused': return 3;
        case 'returning': return 4;
        case 'moving': case 'manual_control': return 5;
        case 'error': return 9;
    }
    return 8; // unbekannt
}
function ro_state_text($code, $ok = 0) {
    /* Gruppe 28 (1.1.23, S15): aus der Sprachdatei ([MELDUNG] STATUS_n, de/en, mit Umlauten). Code 8 MIT ok 1 heisst
     * beim Xiaomi-Treiber "Firmware-Update oder unbekannter Zustand" (E-E5, N10) - nicht "unbekannt". */
    $code = (int) $code;
    if ($code === 8 && (int) $ok === 1) { return ro_t('MELDUNG.STATUS_UPDATE'); }
    if (!in_array($code, array(0, 1, 2, 3, 4, 5, 8, 9), true)) { $code = 8; }
    return ro_t('MELDUNG.STATUS_' . $code);
}

/** Valetudo: DockStatusStateAttribute.VALUE */
function ro_dock_code($txt) {
    switch (strtolower((string) $txt)) {
        case 'idle': return 0;
        case 'pause': return 1;
        case 'emptying': return 2;
        case 'cleaning': return 3;
        case 'drying': return 4;
        case 'error': return 9;
    }
    return -1;
}
/** Valetudo: PresetSelectionStateAttribute.INTENSITY */
function ro_stufe_code($txt) {
    $m = array('off' => 0, 'min' => 1, 'low' => 2, 'medium' => 3,
               'high' => 4, 'max' => 5, 'turbo' => 6, 'custom' => 7);
    $t = strtolower((string) $txt);
    return isset($m[$t]) ? $m[$t] : -1;
}
/** Valetudo: PresetSelectionStateAttribute.MODE */
function ro_modus_code($txt) {
    $m = array('vacuum' => 1, 'mop' => 2, 'vacuum_and_mop' => 3, 'vacuum_then_mop' => 4);
    $t = strtolower((string) $txt);
    return isset($m[$t]) ? $m[$t] : -1;
}
/** Valetudo: ValetudoRobotError.SEVERITY_LEVEL */
function ro_fstufe_code($txt) {
    $m = array('none' => 0, 'info' => 1, 'warning' => 2, 'error' => 3, 'catastrophic' => 4);
    $t = strtolower((string) $txt);
    return isset($m[$t]) ? $m[$t] : -1;
}
/** Valetudo: ValetudoRobotError.SUBSYSTEM */
function ro_fteil_code($txt) {
    $m = array('none' => 0, 'core' => 1, 'power' => 2, 'sensors' => 3, 'motors' => 4,
               'navigation' => 5, 'attachments' => 6, 'dock' => 7);
    $t = strtolower((string) $txt);
    return isset($m[$t]) ? $m[$t] : -1;
}
/** Valetudo: die Klassen unter backend/lib/valetudo_events/events/ */
function ro_event_code($klasse) {
    $m = array('DustBinFullValetudoEvent' => 1,
               'ConsumableDepletedValetudoEvent' => 2,
               'MopAttachmentReminderValetudoEvent' => 3,
               'ErrorStateValetudoEvent' => 4,
               'PendingMapChangeValetudoEvent' => 5,
               'ValetudoUpdatedValetudoEvent' => 6,
               'ValetudoRuntimeErrorValetudoEvent' => 7);
    return isset($m[(string) $klasse]) ? $m[(string) $klasse] : 8;
}
/**
 * Unter welchem Pfad fuehrt DIESES Geraet seine Ereignisliste?
 *
 * Bis 1.1.5 stand '/api/v2/valetudo/events' fest im Quelltext, mit dem
 * Kommentar "sie liegt NICHT unter /robot, sondern unter /valetudo". Am
 * 07.09.2026 am Geraet nachgemessen (Roborock S5, Valetudo 2026.05.0):
 *
 *     /api/v2/valetudo/events   -> HTTP 404
 *     /api/v2/events            -> HTTP 200, eine offene Meldung
 *
 * Der Rueckgabewert ist der Teil HINTER /api/v2/ - beide Aufrufstellen
 * (Liste lesen, Ereignis quittieren) setzen ihn an dieselbe Wurzel an.
 * Gemerkt wird, welcher Pfad getragen hat, damit nicht jeder Seitenaufbau
 * zweimal fragt.
 */
function ro_ereignis_pfad($dev = 1, $setzen = null)
{
    static $pfad = array();
    $dev = (int) $dev;
    if ($setzen !== null) { $pfad[$dev] = (string) $setzen; }
    return isset($pfad[$dev]) ? $pfad[$dev] : '';
}

/**
 * Die Ereignisliste holen - oder null.
 *
 * null heisst NICHT "keine Ereignisse", sondern "nicht gelesen". Genau
 * dieser Unterschied ist bis 1.1.5 verlorengegangen: der Aufrufer sah eine
 * leere Schleife und schrieb EVENT=0 nach Loxone. Wer die Liste nicht lesen
 * kann, sagt es - im Reiter Test steht die Zeile dazu.
 */
function ro_ereignisse($dev = 1)
{
    $r = ro_robot($dev);
    if ($r === null) { return null; }
    // Gruppe 28 (1.1.23): der Xiaomi-Treiber kennt keine Valetudo-Ereignisse - "nicht gelesen", nie "keine".
    if ($r['typ'] === 'miot') { return null; }
    $wurzel = 'http://' . $r['ip'] . ':' . $r['port'] . '/api/v2/';
    $pfade = array('events', 'valetudo/events');
    $gemerkt = ro_ereignis_pfad($dev);
    if ($gemerkt !== '' && $gemerkt !== $pfade[0]) { array_unshift($pfade, $gemerkt); }
    foreach ($pfade as $p) {
        $j = @json_decode((string) ro_get($wurzel . $p, 2, $dev), true);
        /* is_array() REICHT HIER NICHT, und das ist bei der Eichung
         * aufgefallen: der 404-Rumpf eines Valetudo ohne diesen Pfad ist
         * gueltiges JSON ({"error":"Not Found"}), json_decode macht daraus
         * ein Feld, und der Rueckfall waere nie gelaufen - die Fehlermeldung
         * selbst haette als Ereignisliste gegolten. Verlangt wird eine
         * LISTE: fortlaufende Zahlenschluessel. Eine leere Liste ist eine
         * gueltige Antwort und heisst "keine Ereignisse". */
        if (ro_ist_liste($j)) {
            ro_ereignis_pfad($dev, $p);
            return $j;
        }
    }
    return null;
}

/** Eine JSON-LISTE (fortlaufende Zahlenschluessel) - kein Objekt. */
function ro_ist_liste($j)
{
    if (!is_array($j)) { return false; }
    if ($j === array()) { return true; }
    return array_keys($j) === range(0, count($j) - 1);
}

function ro_event_text($code) {
    // Gruppe 28 (1.1.23, S15): aus der Sprachdatei ([MELDUNG] EVENT_n), 0 = kein Ereignis.
    $code = (int) $code;
    if ($code < 1 || $code > 8) { return ''; }
    return ro_t('MELDUNG.EVENT_' . $code);
}

/** Wert aus der Valetudo-Attributliste holen. */
function ro_attr($list, $class, $extra = array()) {
    foreach ((array) $list as $a) {
        if (!isset($a['__class']) || $a['__class'] !== $class) { continue; }
        $ok = true;
        foreach ($extra as $k => $v) {
            if (!isset($a[$k]) || $a[$k] !== $v) { $ok = false; break; }
        }
        if ($ok) { return $a; }
    }
    return null;
}
/** ALLE Attribute einer Klasse - fuer die Anbauteile und die Stufen. */
function ro_attr_alle($list, $class) {
    $out = array();
    foreach ((array) $list as $a) {
        if (isset($a['__class']) && $a['__class'] === $class) { $out[] = $a; }
    }
    return $out;
}

/* ==================================================================
 * Verbrauchsmaterial - Einheit UND Untertyp
 * ==================================================================
 *
 * Bis 1.0.14 lautete die Zuordnung:
 *
 *     if ($typ === 'brush' && $sub === 'main') buerste_haupt
 *     elseif ($typ === 'brush')               buerste_seite
 *     elseif ($typ === 'filter')              filter
 *     elseif ($typ === 'sensor')              sensor
 *
 * und der Wert wurde als STUNDEN beschriftet. Gemessen gegen die Gestalt,
 * die Valetudos Roborock-Umsetzung liefert (Dock-Typ ULTRA):
 *
 *   Valetudo:  brush/main 18000 min = 300 h | brush/side_right 12000 min
 *              filter/main 9000 min | cleaning/sensor 1800 min
 *              brush/dock 87 % | filter/dock 64 % | bin/dock 41 %
 *
 *   Plugin:    BHAUPT 18000 "h" | BSEITE 87 "h" | FILTER 64 "h" | SENSOR -1
 *              MATWARN 0 bei Warnschwelle 10
 *
 * Vier Fehler in vier Zeilen:
 *   1. remaining.unit ist "minutes" oder "percent" - der Faktor 60 fehlte.
 *   2. "sensor" ist ein subType; der TYP heisst "cleaning". SENSOR war
 *      deshalb immer -1.
 *   3. Die Prozentwerte der Absaugstation ueberschrieben die Minutenwerte
 *      des Roboters, weil brush/dock in den brush-Zweig faellt.
 *   4. MaxVal="10000" in der Loxone-Vorlage klemmte die 18000 ab.
 *
 * Die Zuordnung ist jetzt ausgeschrieben. Was sie NICHT kennt, wird nicht
 * verschluckt, sondern gezaehlt und im Reiter Test genannt.
 * ================================================================== */
function ro_verbrauch_feld($typ, $sub)
{
    $t = strtolower((string) $typ);
    $s = strtolower((string) $sub);
    if ($s === '') { $s = 'none'; }
    $karte = array(
        'brush/main'        => 'buerste_haupt',
        'brush/none'        => 'buerste_haupt',
        'brush/all'         => 'buerste_haupt',
        'brush/side_right'  => 'buerste_seite',
        'brush/secondary'   => 'buerste_seite',
        'brush/side_left'   => 'buerste_seite2',
        'brush/dock'        => 'dock_buerste',
        'filter/main'       => 'filter',
        'filter/none'       => 'filter',
        'filter/all'        => 'filter',
        'filter/secondary'  => 'filter2',
        'filter/dock'       => 'dock_filter',
        'cleaning/sensor'   => 'sensor',
        'cleaning/wheel'    => 'raeder',
        'mop/all'           => 'mop',
        'mop/none'          => 'mop',
        'mop/main'          => 'mop',
        'detergent/dock'    => 'reiniger',
        'detergent/none'    => 'reiniger',
        'bin/dock'          => 'dock_behaelter',
        'bin/none'          => 'dock_behaelter',
    );
    $k = $t . '/' . $s;
    return isset($karte[$k]) ? $karte[$k] : '';
}

/** Welche Felder tragen Prozent statt Stunden? */
function ro_verbrauch_prozentfelder()
{
    return array('dock_buerste', 'dock_filter', 'dock_behaelter', 'reiniger');
}

/* ==================================================================
 * Ausfall des Roboters: der letzte Messwert bleibt (C3, Entscheidung Nr. 28)
 * ==================================================================
 *
 * Bis 1.1.11 trug ro_state() bei einem Ausfall Platzhalter: CODE=8, BATT=0,
 * FILTER=-1 ... - eine Logik "Batterie < 20 %" loeste bei jedem Funkloch aus
 * (Code-Pruefer Fall E7, MQTT-Pruefer Fall s07). Entscheidung Nr. 28 vom
 * 01.10.2026: die Zustaende bleiben auf dem letzten Messwert, OK geht auf 0,
 * und allein CODE 8 ("nicht erreichbar") geht als benannte Ausnahme hinaus -
 * an ihm haengen in der Anlage drei Schwellwertschalter. Endpunkt und MQTT
 * verhalten sich gleich: der Endpunkt nennt die letzten Werte, MQTT sendet die
 * Geraetewerte gar nicht (der Broker behaelt den letzten Stand).
 *
 * Der letzte erfolgreiche Zustand liegt in /tmp/<ordner>/gemessen_N.json,
 * zusammen mit der Adresse, unter der er gemessen wurde: nach einem Wechsel
 * der Roboteradresse gilt er nicht mehr. Gab es noch keine Messung, bleiben
 * die Platzhalter - es gibt dann keinen Wert, der stehen bleiben koennte.
 *
 * Teilausfall: liefert eine Nebenabfrage keine Liste, kommt ihre Gruppe aus
 * derselben Datei (ro_teil_uebernehmen()); ueber MQTT geht sie nicht hinaus.
 */
function ro_teil_felder()
{
    return array(
        'statistik' => array('flaeche', 'dauer'),
        'gesamt'    => array('flaeche_gesamt', 'dauer_gesamt', 'anzahl_gesamt'),
        'verbrauch' => array('buerste_haupt', 'buerste_seite', 'buerste_seite2', 'filter', 'filter2',
                             'sensor', 'raeder', 'mop', 'dock_buerste', 'dock_filter', 'dock_behaelter',
                             'reiniger', 'material_fremd'),
        'ereignisse' => array('event', 'evtyp', 'evtext', 'evmuell', 'evid'),
    );
}

/** Die Adresse, unter der ein Zustand gemessen wurde - fuer gemessen_N.json. */
function ro_gemessen_adresse($r)
{
    /* Gruppe 28 (1.1.23, N4): typbewusst - beim Typwechsel auf derselben Adresse uebernaehme ein Ausfall des T12 sonst
     * die letzten Valetudo-Messwerte. Valetudo behaelt die Form ip:port (eine Messung von 1.1.22 gilt nach dem Update
     * weiter), der Xiaomi-Treiber heisst miot|ip:port. */
    if (!is_array($r)) { return ''; }
    $a = (string) $r['ip'] . ':' . (int) $r['port'];
    return (isset($r['typ']) && $r['typ'] === 'miot') ? 'miot|' . $a : $a;
}

/** Der letzte erfolgreich gemessene Zustand dieses Roboters, oder null. */
function ro_gemessen_lesen($dev, $r)
{
    $f = ro_tmpdir() . '/gemessen_' . (int) $dev . '.json';
    if ($r === null || !is_file($f)) { return null; }
    $d = json_decode((string) @file_get_contents($f), true);
    if (!is_array($d) || !isset($d['adresse'], $d['st']) || !is_array($d['st'])
        || (string) $d['adresse'] !== ro_gemessen_adresse($r) || !isset($d['st']['ts'])) {
        return null;
    }
    // 1.1.37: eine Messung einer Vorfassung mit Dauer/Flaeche ausserhalb des Feldbereichs traegt -1 weiter.
    return ro_bilanz_gespeichert($d['st']);
}

/** Ausfall: die Werte des letzten erfolgreichen Abrufs, OK=0, CODE=8. */
function ro_state_ausfall(array $platz, $vorher)
{
    if (!is_array($vorher)) { return $platz; }
    $aus = $vorher;
    foreach ($platz as $k => $w) {
        if (!array_key_exists($k, $aus)) { $aus[$k] = $w; }
    }
    $aus['ok'] = 0;
    $aus['code'] = 8;
    $aus['text'] = ro_state_text(8);
    $aus['name'] = $platz['name'];
    $aus['messung_ts'] = (int) $vorher['ts'];
    $aus['ts'] = $platz['ts'];
    return $aus;
}

/** Teilausfall: die Felder einer Gruppe aus der letzten Messung uebernehmen. */
function ro_teil_uebernehmen(array $st, $vorher, $gruppe)
{
    if (!is_array($vorher)) { return $st; }
    $felder = ro_teil_felder();
    foreach ($felder[$gruppe] as $k) {
        if (array_key_exists($k, $vorher)) { $st[$k] = $vorher[$k]; }
    }
    return $st;
}

/** Kompletter Zustand eines Roboters (mit Cache). */
function ro_state($dev = 1, $force = false) {
    $cfg = ro_config();
    $dev = max(1, (int) $dev);
    $r = ro_robot($dev);
    $cache = ro_tmpdir() . '/state_' . $dev . '.json';
    if (!$force && is_file($cache) && time() - filemtime($cache) < max(5, (int) $cfg['cache_sec'])) {
        $c = json_decode((string) @file_get_contents($cache), true);
        if (is_array($c)) { return $c; }
    }
    // C3: der letzte erfolgreich gemessene Zustand (fuer Ausfall und Teilausfall).
    $vorher = ro_gemessen_lesen($dev, $r);
    $st = array('ok' => 0, 'name' => $r ? $r['name'] : '-', 'code' => 8, 'text' => ro_state_text(8),
                // Gruppe 2 (1.1.22, -1-Regel, Entwurf sv E2/E3): ohne Messung -1 statt 0 - Akku und Reinigungsbilanz.
                'batterie' => -1, 'laedt' => 0,
                'fehler' => 0, 'fehlertext' => '', 'fstufe' => -1, 'fteil' => -1,
                'flaeche' => -1, 'dauer' => -1, 'letzte' => 0,
                'flaeche_gesamt' => -1, 'dauer_gesamt' => -1, 'anzahl_gesamt' => -1,
                'buerste_haupt' => -1, 'buerste_seite' => -1, 'buerste_seite2' => -1,
                'filter' => -1, 'filter2' => -1, 'sensor' => -1, 'raeder' => -1, 'mop' => -1,
                'dock_buerste' => -1, 'dock_filter' => -1, 'dock_behaelter' => -1, 'reiniger' => -1,
                'material_warn' => 0, 'material_fremd' => array(),
                'behaelter' => -1, 'wassertank' => -1, 'wischer' => -1, 'dock' => -1,
                'saugstufe' => -1, 'wasserstufe' => -1, 'modus' => -1,
                'event' => 0, 'evtyp' => 0, 'evtext' => '', 'evmuell' => 0, 'evid' => '', 'evoffen' => array(),
                'evlesbar' => 0,
                // Welche Nebenabfragen eine LISTE geliefert haben (siehe
                // ro_mqtt_platzhalter()); 0 = Platzhalter.
                'teil_ok' => array('statistik' => 0, 'gesamt' => 0, 'verbrauch' => 0),
                // C3: wann die Werte gemessen wurden (bei Ausfall: die letzte Messung).
                'messung_ts' => 0,
                // Gruppe 28 (1.1.23): Treiber der Zeile und Grund eines Ausfalls (nur fuer Protokoll und Reiter Test).
                'typ' => $r ? $r['typ'] : 'valetudo', 'grund' => '',
                'ts' => time());
    if ($r === null) {
        return $st;
    }
    /* Gruppe 28 (1.1.23, E-E1): der Geraeteteil je Treiber, der Schluss (Ausfall, Fertig-Erkennung, gemessen_N,
     * Zwischenspeicher, Protokoll) ist EINER fuer beide. */
    if ($r['typ'] === 'miot') {
        $st = ro_miot_state($dev, $r, $st, $vorher);
    } else {
        $st = ro_valetudo_state($dev, $r, $st, $vorher, $cfg);
    }
    if ($st['ok'] !== 1) {
        // C3 (Nr. 28): die letzten Messwerte, OK=0, CODE=8.
        $grund = $st['grund'];
        $st = ro_state_ausfall($st, $vorher);
        $st['grund'] = $grund;
        $st['typ'] = $r['typ'];
        ro_write_json($cache, $st);
        ro_log_if_changed('status_' . $dev, 'Status=' . $st['text'] . ' (' . ro_ausfall_grund_text($r['typ'], $grund) . ')');
        return $st;
    }
    $st['text'] = ro_state_text($st['code'], $st['ok']);
    // Dritter Nachbau (Fahrprobe T12): beim Reinigen die Taetigkeit des Xiaomi-Roboters, z. B. "reinigt (wischt)" -
    // die Statuszahl bleibt 2 wie bei Valetudo (Musterprojekt/Statustexte unveraendert).
    if ($r['typ'] === 'miot' && $st['code'] === 2 && !empty($st['taetigkeit'])
            && preg_match('/^MIOT_STATUS_\d{1,2}\z/', (string) $st['taetigkeit'])) {
        $st['text'] .= ' (' . ro_t('MELDUNG.' . $st['taetigkeit']) . ')';
    }

    // C3, Teilausfall: die Ereignisse der letzten Messung, wenn die Liste nicht lesbar war (der T12 hat keine).
    if (empty($st['evlesbar'])) { $st = ro_teil_uebernehmen($st, $vorher, 'ereignisse'); }

    // Zeitpunkt der letzten Reinigung merken (Wechsel von "reinigt" auf etwas anderes)
    $lastf = ro_datadir() . '/last_' . $dev . '.json';
    $prev = is_file($lastf) ? (json_decode((string) @file_get_contents($lastf), true) ?: array()) : array();
    $st['letzte'] = isset($prev['letzte']) ? (int) $prev['letzte'] : 0;
    $prevcode = isset($prev['code']) ? (int) $prev['code'] : -1;
    /* Dieselbe Bedingung wie in ro_events_check(). Bis 1.0.14 standen hier
     * zwei verschiedene: ro_state() wertete JEDEN Wechsel weg von 2 aus
     * (ausser 3), ro_events_check() nur den nach 0/1/4. Beim Uebergang
     * "reinigt -> faehrt" schrieb das Protokoll deshalb "Reinigung beendet ...
     * in 0 min" und setzte den Zeitstempel, ohne dass eine Meldung herausging. */
    $lief = ro_reinigung_lief($prev);
    if ($lief && ro_reinigung_beendet($st['code'])) {
        $st['letzte'] = time();
        ro_write_json($lastf, array('code' => $st['code'], 'letzte' => $st['letzte']));
        ro_log('Reinigung beendet (' . $st['name'] . '): ' . $st['flaeche'] . ' m2 in ' . $st['dauer'] . ' min');
    } elseif ($prevcode !== $st['code']) {
        ro_write_json($lastf, array('code' => $st['code'], 'letzte' => $st['letzte'], 'lief' => ro_lief_danach($lief, $st['code'])));
    }
    // C3: der letzte erfolgreiche Zustand, mit der Adresse, unter der er gemessen wurde.
    $st['messung_ts'] = $st['ts'];
    ro_write_json(ro_tmpdir() . '/gemessen_' . $dev . '.json',
        array('adresse' => ro_gemessen_adresse($r), 'st' => $st));
    ro_write_json($cache, $st);
    ro_log_if_changed('status_' . $dev, 'Status=' . $st['text'] . ' Batterie=' . $st['batterie']
        . '% Fehler=' . $st['fehler'] . ' Material-Warnung=' . $st['material_warn']
        . ' Ereignisse=' . $st['event'] . ($r['typ'] === 'miot' ? ' (Xiaomi MIoT ' . (int) $st['miot_status'] . ')' : ''));
    return $st;
}

/** Gilt eine Reinigung als beendet? EINE Bedingung fuer beide Aufrufer. */
function ro_reinigung_beendet($code)
{
    return in_array((int) $code, array(0, 1, 4), true);
}

/**
 * 1.1.30 (SR-2): lief eine Reinigung, als der Merker geschrieben wurde? Bis 1.1.29 zaehlte nur der direkte Vorgaenger 2:
 * nach 2 -> 3 -> 4 (Pause, dann heim) oder 2 -> 5 -> 4 blieben die Fertig-Meldung und der Zeitstempel aus. Pause und Code 5
 * halten den Merker, ohne selbst das Ende zu sein (ro_reinigung_beendet). Ein Merker der Vorfassung kennt nur "code".
 */
function ro_reinigung_lief(array $prev)
{
    return !empty($prev['lief']) || (isset($prev['code']) && (int) $prev['code'] === 2);
}

function ro_lief_danach($lief, $code)
{
    return (int) $code === 2 || ($lief && in_array((int) $code, array(3, 5), true));
}

/**
 * 1.1.30 (SR-1): Valetudo fuehrt die Ruhezeit in UTC (frontend/.../DoNotDisturb.tsx setUTCHours/getUTCHours, Anzeige "UTC:";
 * backend RoborockDoNotDisturbCapability: "Valetudo aims to use UTC only and leave timezone conversion stuff to the
 * frontend"). Im Plugin gilt Ortszeit: "22:00-07:00" hiess bis 1.1.29 im Winter 23:00-08:00. Der Abstand ist der von heute,
 * wie in der Oberflaeche von Valetudo; nach einem Wechsel der Sommerzeit verschiebt sich eine gesetzte Ruhezeit um eine Stunde.
 */
function ro_ruhezeit_utc($stunde, $minute, $nach_utc, $abstand_s = null)
{
    $abstand = (int) (($abstand_s === null ? (int) date('Z') : (int) $abstand_s) / 60);
    $m = (int) $stunde * 60 + (int) $minute + ($nach_utc ? -$abstand : $abstand);
    $m = (($m % 1440) + 1440) % 1440;
    return array('hour' => (int) ($m / 60), 'minute' => $m % 60);
}

/* ---------------- Steuerung ---------------- */

/**
 * Steuerbefehl an den Roboter. Valetudo erwartet PUT mit JSON - das Plugin macht
 * daraus einen einfachen GET-Aufruf, den Loxone direkt als virtuellen Ausgang
 * senden kann.
 *
 * Die Routen sind aus dem Valetudo-Quelltext uebernommen; die beiden Befehle,
 * die bis 1.0.14 ins Leere liefen, stehen im Kopf dieser Datei.
 */
function ro_command($cmd, $dev = 1, $param = '') {
    $r = ro_robot($dev);
    if ($r === null) { return array(0, 'Roboter nicht konfiguriert'); }
    /* Gruppe 28 (1.1.23, E-E7): eine Xiaomi-Zeile geht an den miIO-Treiber - dieselben Befehlsnamen, was der T12
     * nicht kann, quittiert ro_miot_command() mit NICHT_UNTERSTUETZT. Protokoll ohne Token und ohne Antwort. */
    if ($r['typ'] === 'miot') {
        $cmd = strtolower(trim((string) $cmd));
        $param = (string) $param;
        list($ok, $info) = ro_miot_command($cmd, $r, $param);
        ro_log('Befehl "' . $cmd . ($param !== '' ? ' ' . $param : '') . '" an ' . $r['name'] . ' -> Xiaomi MIoT '
               . $info . ro_befehl_quelle_zusatz());
        if ($ok) { @unlink(ro_tmpdir() . '/state_' . (int) $dev . '.json'); }
        return array($ok, $info);
    }
    $wurzel = 'http://' . $r['ip'] . ':' . $r['port'] . '/api/v2/';
    $base = $wurzel . 'robot/capabilities/';
    $cmd = strtolower(trim((string) $cmd));
    $param = (string) $param;
    switch ($cmd) {
        case 'start': case 'stop': case 'pause': case 'home':
            $a = array('start' => 'start', 'stop' => 'stop', 'pause' => 'pause', 'home' => 'home');
            list($code, $body) = ro_put($base . 'BasicControlCapability', array('action' => $a[$cmd]), 4, $r);
            break;
        case 'locate':
            list($code, $body) = ro_put($base . 'LocateCapability', array('action' => 'locate'), 4, $r);
            break;
        case 'segments': // Raeume reinigen, z. B. param=1,4  oder  1,4x2 (zwei Durchgaenge)
            $wdh = 1;
            if (preg_match('/^(.*?)x([1-9])$/', $param, $m)) { $param = $m[1]; $wdh = (int) $m[2]; }
            $ids = array();
            foreach (explode(',', $param) as $s) {
                $s = trim($s);
                if ($s !== '') { $ids[] = $s; }
            }
            if (!$ids) { return array(0, 'keine Raum-IDs angegeben'); }
            list($code, $body) = ro_put($base . 'MapSegmentationCapability',
                array('action' => 'start_segment_action', 'segment_ids' => $ids,
                      'iterations' => $wdh, 'customOrder' => true), 4, $r);
            break;
        case 'fan':    // Saugstaerke
        case 'wasser': // Wischwassermenge
        case 'modus':  // Betriebsart
            /* Valetudo haengt an alle drei Faehigkeiten den
             * PresetSelectionCapabilityRouter. Der kennt GET /presets und
             * PUT /preset - ein PUT auf die Wurzel trifft keine Route und
             * antwortet 404. Genau das tat das Plugin bis 1.0.14. */
            $faehig = array('fan' => 'FanSpeedControlCapability',
                            'wasser' => 'WaterUsageControlCapability',
                            'modus' => 'OperationModeControlCapability');
            if ($param === '') { return array(0, 'keine Stufe angegeben'); }
            list($code, $body) = ro_put($base . $faehig[$cmd] . '/preset',
                array('name' => $param), 4, $r);
            break;
        case 'goto': // Position anfahren, param = X,Y in Kartenkoordinaten
            /* Valetudo verlangt coordinates{x,y}. Der frueher benutzte
             * Schluessel goToLocationId kommt im gesamten Valetudo-Quelltext
             * nicht vor; gespeicherte Positionen wurden am 15.04.2022 entfernt
             * ("feat!: Remove ZonePresets and GoToLocationPresets"). */
            if (!preg_match('/^(-?\d+)\s*,\s*(-?\d+)$/', $param, $m)) {
                return array(0, 'goto braucht X,Y in Kartenkoordinaten');
            }
            list($code, $body) = ro_put($base . 'GoToLocationCapability',
                array('action' => 'goto', 'coordinates' => array('x' => (int) $m[1], 'y' => (int) $m[2])), 4, $r);
            break;
        case 'zone': // Zonenreinigung, param = X1,Y1,X2,Y2[xN]
            $wdh = 1;
            if (preg_match('/^(.*?)x([1-9])$/', $param, $m)) { $param = $m[1]; $wdh = (int) $m[2]; }
            if (!preg_match('/^(-?\d+),(-?\d+),(-?\d+),(-?\d+)$/', $param, $m)) {
                return array(0, 'zone braucht X1,Y1,X2,Y2 in Kartenkoordinaten');
            }
            $x1 = (int) $m[1]; $y1 = (int) $m[2]; $x2 = (int) $m[3]; $y2 = (int) $m[4];
            list($code, $body) = ro_put($base . 'ZoneCleaningCapability', array(
                'action' => 'clean', 'iterations' => $wdh,
                'zones' => array(array('points' => array(
                    'pA' => array('x' => $x1, 'y' => $y1),
                    'pB' => array('x' => $x2, 'y' => $y1),
                    'pC' => array('x' => $x2, 'y' => $y2),
                    'pD' => array('x' => $x1, 'y' => $y2))))), 4, $r);
            break;
        case 'reset': // Verbrauchsteil zuruecksetzen, param = filter/main
            if (!preg_match('#^([a-z]+)(?:/([a-z_]+))?$#', $param, $m)) {
                return array(0, 'reset braucht z. B. filter/main');
            }
            $pfad = $m[1] . (isset($m[2]) && $m[2] !== '' ? '/' . $m[2] : '');
            list($code, $body) = ro_put($base . 'ConsumableMonitoringCapability/' . $pfad,
                array('action' => 'reset'), 6, $r);
            break;
        case 'absaugen':
            list($code, $body) = ro_put($base . 'AutoEmptyDockManualTriggerCapability',
                array('action' => 'trigger'), 6, $r);
            break;
        case 'wischwaschen':
            list($code, $body) = ro_put($base . 'MopDockCleanManualTriggerCapability',
                array('action' => 'trigger'), 6, $r);
            break;
        case 'wischtrocknen':
            list($code, $body) = ro_put($base . 'MopDockDryManualTriggerCapability',
                array('action' => 'trigger'), 6, $r);
            break;
        case 'ruhezeit': // param = 22:00-07:00  oder  aus
            if (strtolower($param) === 'aus') {
                $alt = ro_ruhezeit($dev, true);   // vor dem Schreiben frisch lesen
                $von = is_array($alt) ? $alt['start'] : array('hour' => 22, 'minute' => 0);
                $bis = is_array($alt) ? $alt['end'] : array('hour' => 7, 'minute' => 0);
                list($code, $body) = ro_put($base . 'DoNotDisturbCapability',
                    array('enabled' => false, 'start' => $von, 'end' => $bis), 4, $r);
                break;
            }
            /* Das Muster laesst nur echte Uhrzeiten durch, und die Zahlen gehen
             * danach UNVERAENDERT hinaus. Bis 1.1.3 hiess es ([0-2]?\d) und traf
             * damit auch 24 bis 29; das min(23, ...) dahinter bog den Wert dann
             * still zurecht. Gemessen am 04.09.2026 gegen eine zaehlende
             * Gegenstelle: ?cmd=ruhezeit&p=29:30-07:00 meldete CMD;OK=1 und
             * stellte am Geraet 23:30 ein. "Eingaben werden abgewiesen und
             * gemeldet, nie still zurechtgebogen." */
            if (!preg_match('/^([01]\d|2[0-3]|\d):([0-5]\d)-([01]\d|2[0-3]|\d):([0-5]\d)$/', $param, $m)) {
                return array(0, 'ruhezeit braucht HH:MM-HH:MM (00:00 bis 23:59) oder "aus"');
            }
            list($code, $body) = ro_put($base . 'DoNotDisturbCapability', array(
                'enabled' => true,
                'start' => ro_ruhezeit_utc((int) $m[1], (int) $m[2], true),
                'end'   => ro_ruhezeit_utc((int) $m[3], (int) $m[4], true)), 4, $r);
            break;
        case 'evquittieren': // offenes Ereignis wegdruecken
            $st = ro_state($dev);
            $id = $param !== '' ? $param : (string) $st['evid'];
            /* UNTERSTRICH GEHOERT DAZU. Die Wache liess bis 1.1.5 nur
             * [A-Za-z0-9-] durch; am 07.09.2026 am Geraet gelesen heisst eine
             * echte Kennung "consumable_depleted_cleaning_sensor". Der Befehl
             * haette sie mit "kein quittierbares Ereignis" abgewiesen - und
             * zwar genau die Ereignisse, um die es geht. */
            if ($id === '' || !preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $id)) {
                return array(0, 'kein quittierbares Ereignis');
            }
            /* Derselbe Pfad wie beim Lesen. Steht er noch nicht fest, wird
             * die Liste einmal geholt - sonst ginge der PUT an eine Adresse,
             * die dieses Geraet gar nicht kennt. */
            $evpfad = ro_ereignis_pfad($dev);
            if ($evpfad === '') {
                ro_ereignisse($dev);
                $evpfad = ro_ereignis_pfad($dev);
            }
            if ($evpfad === '') { $evpfad = 'events'; }
            list($code, $body) = ro_put($wurzel . $evpfad . '/' . rawurlencode($id) . '/interact',
                array('interaction' => 'ok'), 4, $r);
            break;
        default:
            return array(0, 'unbekannter Befehl');
    }
    $ok = ($code >= 200 && $code < 300) ? 1 : 0;
    // Gruppe 2 (1.1.22): ein Befehl ueber die Befehlsbruecke traegt "(MQTT)" (ro_befehl_quelle(), Entwurf sv 3.3).
    ro_log('Befehl "' . $cmd . ($param !== '' ? ' ' . $param : '') . '" an ' . $r['name'] . ' -> HTTP ' . $code . ($ok ? '' : ' FEHLER ' . substr($body, 0, 120))
           . ro_befehl_quelle_zusatz());
    if ($ok) {
        // Der Zustand ist nach einem Befehl veraltet - sonst zeigt die
        // Oberflaeche bis zu cache_sec Sekunden lang den alten.
        @unlink(ro_tmpdir() . '/state_' . (int) $dev . '.json');
        if ($cmd === 'ruhezeit') { @unlink(ro_tmpdir() . '/dnd_' . (int) $dev . '.json'); }
    }
    return array($ok, 'HTTP ' . $code);
}

/* ---------------- Gleichwert-Unterdrueckung fuer Sollwerte (X-7) ----------------
 *
 * C4 (Durchgang 01.10.2026, Entscheidungen Nr. 19 und 28): derselbe Sollwert
 * fuer denselben Roboter innerhalb von 60 s geht nicht noch einmal an
 * Valetudo - der Endpunkt antwortet HTTP 200 mit UNVERAENDERT=1. Kein 429:
 * ein anderer Wert geht sofort hinaus.
 *
 * Gebremst werden NUR die Sollwerte fan, wasser, modus und ruhezeit,
 * verglichen mit dem zuletzt GESENDETEN Wert (Nr. 28). Start, Stopp, Pause,
 * Heim und die Raum- und Zonenauftraege sind Auftraege: wer nach einem Stopp
 * am Geraet erneut "start" schickt, will, dass er wirkt. locate, goto, reset,
 * absaugen, wisch* und evquittieren sind Ereignisse. Bis 1.1.11 gab es keine
 * Bremse: zweimal ?cmd=fan&p=max ergab zwei PUTs (Code-Pruefer Fall E3).
 *
 * Merker unter flock, geoeffnet mit "e" (close-on-exec), faellt geschlossen
 * aus (503). Der Befehl wird VOR dem Senden vorgemerkt; scheitert er (OK=0),
 * wird der Eintrag wieder verworfen. Bauform BYD Autos 0.9.22.
 */
define('RO_GLEICHWERT_S', 60);

/** Pfad des Merkers. */
function ro_gleichwert_datei()
{
    return ro_tmpdir() . '/gleichwert.json';
}

/** Der Vergleichswert eines Sollwert-Befehls, oder null (nicht gebremst). */
function ro_gleichwert_wert($cmd, $param)
{
    if (!in_array($cmd, array('fan', 'wasser', 'modus', 'ruhezeit'), true)) { return null; }
    return strtolower(trim((string) $param));
}

/**
 * Vor dem Senden. Rueckgabe: array(Urteil, Sekunden, Marke).
 *   'UNVERAENDERT' - derselbe Wert ging vor weniger als 60 s hinaus;
 *   'MERKER'       - der Merker laesst sich nicht oeffnen, sperren oder
 *                    schreiben: geschlossen ausfallen;
 *   ''             - senden; der Befehl ist dann unter der Marke vorgemerkt.
 */
function ro_gleichwert_pruefen($schluessel, $wert)
{
    $fh = @fopen(ro_gleichwert_datei(), 'c+e');
    if ($fh === false || !@flock($fh, LOCK_EX)) {
        if (is_resource($fh)) { fclose($fh); }
        return array('MERKER', 0, '');
    }
    $m = json_decode((string) stream_get_contents($fh), true);
    if (!is_array($m)) { $m = array(); }    // unlesbar gilt als leer: im Zweifel senden
    $jetzt = time();
    if (isset($m[$schluessel]) && is_array($m[$schluessel]) && isset($m[$schluessel]['w'], $m[$schluessel]['t'])
        && is_scalar($m[$schluessel]['w']) && is_scalar($m[$schluessel]['t'])) {
        $seit = $jetzt - (int) $m[$schluessel]['t'];
        if ($seit >= 0 && $seit < RO_GLEICHWERT_S && (string) $m[$schluessel]['w'] === (string) $wert) {
            flock($fh, LOCK_UN);
            fclose($fh);
            return array('UNVERAENDERT', $seit, '');
        }
    }
    foreach ($m as $k => $e) {
        if (!is_array($e) || !isset($e['t']) || !is_scalar($e['t'])
            || $jetzt - (int) $e['t'] >= RO_GLEICHWERT_S || (int) $e['t'] > $jetzt) {
            unset($m[$k]);
        }
    }
    $marke = bin2hex(random_bytes(6));
    $m[$schluessel] = array('w' => (string) $wert, 't' => $jetzt, 'm' => $marke);
    $js = json_encode($m);
    $ok = $js !== false && ftruncate($fh, 0) && rewind($fh)
          && fwrite($fh, $js) === strlen($js) && fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    if (!$ok) { return array('MERKER', 0, ''); }
    return array('', 0, $marke);
}

/** Einen Eintrag verwerfen (nach OK=0) - nur den eigenen (Marke). */
function ro_gleichwert_vergessen($schluessel, $marke)
{
    $f = ro_gleichwert_datei();
    clearstatcache(true, $f);
    if (!is_file($f)) { return true; }
    $fh = @fopen($f, 'c+e');
    if ($fh === false || !@flock($fh, LOCK_EX)) {
        if (is_resource($fh)) { fclose($fh); }
        return false;
    }
    $m = json_decode((string) stream_get_contents($fh), true);
    $ok = true;
    if (is_array($m) && isset($m[$schluessel]['m']) && (string) $m[$schluessel]['m'] === (string) $marke) {
        unset($m[$schluessel]);
        $js = json_encode($m);
        $ok = $js !== false && ftruncate($fh, 0) && rewind($fh)
              && fwrite($fh, $js) === strlen($js) && fflush($fh);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $ok;
}

/** Die Befehle, die ?cmd= annimmt - EINE Liste fuer Endpunkt, Vorlage und Anleitung. */
function ro_befehle()
{
    /* U12 (Durchgang 01.10.2026): die Erklaerspalte [1] kommt aus der
     * Sprachdatei ([BEFEHL]); der deutsche Text hier bleibt nur als
     * Rueckfall. Bis 1.1.11 stand er in der englischen Oberflaeche deutsch da
     * (Oberflaechen-Pruefer, LBLANG=en). Die Spalte [2] ist der Kachelname
     * der Vorlage und bleibt deutsch wie die Vorlage selbst. */
    $b = array(
        'start'         => array('', 'Reinigung starten', 'starten'),
        'stop'          => array('', 'Stoppen', 'stoppen'),
        'pause'         => array('', 'Pausieren', 'pausieren'),
        'home'          => array('', 'Zur Ladestation', 'zur Ladestation'),
        'locate'        => array('', 'Roboter piepsen lassen', 'piepsen lassen'),
        'segments'      => array('1,4', 'Nur bestimmte Räume reinigen (IDs im Reiter Test; "1,4x2" = zwei Durchgänge)', 'Räume reinigen'),
        'zone'          => array('2000,2000,3000,3000', 'Zone reinigen, X1,Y1,X2,Y2 in Kartenkoordinaten', 'Zone reinigen'),
        'goto'          => array('2500,1800', 'Position anfahren, X,Y in Kartenkoordinaten', 'Position anfahren'),
        'fan'           => array('max', 'Saugstärke: off, min, low, medium, high, max, turbo', 'Saugstärke setzen'),
        'wasser'        => array('low', 'Wischwassermenge: off, min, low, medium, high, max', 'Wischwasser setzen'),
        'modus'         => array('vacuum', 'Betriebsart: vacuum, mop, vacuum_and_mop, vacuum_then_mop', 'Betriebsart setzen'),
        'absaugen'      => array('', 'Absaugstation von Hand auslösen', 'absaugen'),
        'wischwaschen'  => array('', 'Wischmodul in der Station waschen', 'Wischmodul waschen'),
        'wischtrocknen' => array('', 'Wischmodul in der Station trocknen', 'Wischmodul trocknen'),
        'reset'         => array('filter/main', 'Verbrauchsteil zurücksetzen (filter/main, brush/main, brush/side_right, cleaning/sensor, mop/all)', 'Teil zurücksetzen'),
        'ruhezeit'      => array('22:00-07:00', 'Nicht-stören-Zeit setzen; "aus" schaltet sie ab', 'Ruhezeit setzen'),
        'evquittieren'  => array('', 'Offenes Valetudo-Ereignis wegdrücken', 'Ereignis quittieren'),
    );
    foreach ($b as $name => $z) {
        $t = ro_t('BEFEHL.' . strtoupper($name));
        if ($t !== 'BEFEHL.' . strtoupper($name)) { $b[$name][1] = $t; }
    }
    return $b;
}

/**
 * Nicht-stoeren-Zeit lesen. Valetudo: DoNotDisturbCapability, GET /
 *
 * MIT Zwischenspeicher, seit 1.1.4. Die Selbstpruefung steht im Reiter Test,
 * der Reiter Test wird aber bei JEDEM Seitenaufbau mitgerendert - auch beim
 * Reiter Protokoll. Gemessen am 04.09.2026 gegen eine zaehlende Gegenstelle:
 * erster Seitenaufruf 10 Abrufe, jeder weitere genau EINER, und das war
 * dieser hier. ro_state() (cache_sec), ro_segments() und ro_capabilities()
 * (je eine Stunde) puffern; diese eine Abfrage tat es als einzige nicht.
 */
function ro_ruhezeit($dev = 1, $force = false)
{
    $dev = max(1, (int) $dev);
    $cache = ro_tmpdir() . '/dnd_' . $dev . '.json';
    if (!$force && is_file($cache) && time() - filemtime($cache) < 300) {
        $c = json_decode((string) @file_get_contents($cache), true);
        return is_array($c) && array_key_exists('d', $c) ? $c['d'] : null;
    }
    $r = ro_robot($dev);
    if ($r === null || $r['typ'] === 'miot') { return null; }   // Gruppe 28: der T12 hat keine Valetudo-Ruhezeit
    $j = @json_decode((string) ro_get('http://' . $r['ip'] . ':' . $r['port']
        . '/api/v2/robot/capabilities/DoNotDisturbCapability', 2, $dev), true);
    $j = is_array($j) ? $j : null;
    /* Auch das Nichtergebnis wird gemerkt - sonst fragt jeder Seitenaufbau
     * erneut, und bei einem stummen Geraet kostet das je Aufruf zwei Sekunden. */
    ro_write_json($cache, array('d' => $j));
    return $j;
}

/**
 * Raumliste (Segmente) - mit Zwischenspeicher.
 *
 * Bis 1.0.14 rief diese Funktion ro_get() OHNE $dev: der Stumm-Merker griff
 * nicht, einen Zwischenspeicher gab es nicht, und die Oberflaeche wie der
 * unangemeldete Endpunkt warteten bei jedem Aufruf 2 Sekunden auf einen
 * Roboter, von dem laengst bekannt war, dass er schweigt.
 */
function ro_segments($dev = 1, $force = false) {
    $dev = max(1, (int) $dev);
    $cache = ro_tmpdir() . '/segments_' . $dev . '.json';
    if (!$force && is_file($cache) && time() - filemtime($cache) < 3600) {
        $c = json_decode((string) @file_get_contents($cache), true);
        if (is_array($c)) { return $c; }
    }
    $r = ro_robot($dev);
    // Gruppe 28 (1.1.23, E-E8): beim T12 gibt es keine Raumnamen; seine Raum-IDs liest nur der offene Reiter Test roh.
    if ($r === null || $r['typ'] === 'miot') { return array(); }
    $j = @json_decode((string) ro_get('http://' . $r['ip'] . ':' . $r['port']
        . '/api/v2/robot/capabilities/MapSegmentationCapability', 2, $dev), true);
    $out = array();
    foreach ((ro_ist_liste($j) ? $j : array()) as $e) {
        if (is_array($e) && isset($e['id'])) {
            $out[(string) $e['id']] = isset($e['name']) ? (string) $e['name'] : ('Raum ' . $e['id']);
        }
    }
    /* Gruppe 28 (1.1.23, E2): gemerkt wird nur eine LISTE (auch eine leere) - ein Fehlerrumpf {"message": ..} einer
     * 404/500 galt bis 1.1.22 eine Stunde lang als "keine Raeume". */
    if (ro_ist_liste($j)) { ro_write_json($cache, $out); }
    return $out;
}

/**
 * Welche Faehigkeiten hat DIESER Roboter?
 *
 * Valetudo: GET /api/v2/robot/capabilities liefert die Namensliste. Ohne sie
 * zeigt die Oberflaeche Knoepfe fuer Dinge, die das Geraet nicht kann, und der
 * Anwender sucht den Fehler bei sich.
 */
function ro_capabilities($dev = 1, $force = false) {
    $dev = max(1, (int) $dev);
    $cache = ro_tmpdir() . '/caps_' . $dev . '.json';
    if (!$force && is_file($cache) && time() - filemtime($cache) < 3600) {
        $c = json_decode((string) @file_get_contents($cache), true);
        if (is_array($c)) { return $c; }
    }
    $r = ro_robot($dev);
    // Gruppe 28: beim T12 gilt die feste Liste ro_miot_befehle() - Valetudo-Faehigkeiten gibt es dort nicht.
    if ($r === null || $r['typ'] === 'miot') { return array(); }
    $j = @json_decode((string) ro_get('http://' . $r['ip'] . ':' . $r['port']
        . '/api/v2/robot/capabilities', 2, $dev), true);
    /* Gruppe 28 (1.1.23, E2): nur eine LISTE zaehlt (und wird gemerkt) - der Fehlerrumpf {"message": ..} einer 404
     * ergab bis 1.1.22 die "Faehigkeit" "Not Found". */
    $out = array();
    if (ro_ist_liste($j)) {
        foreach ($j as $e) { if (is_string($e)) { $out[] = $e; } }
        ro_write_json($cache, $out);
    }
    return $out;
}
function ro_kann($dev, $faehigkeit) {
    $c = ro_capabilities($dev);
    // Eine leere Liste heisst "nicht feststellbar", nicht "kann nichts".
    return $c ? in_array($faehigkeit, $c, true) : null;
}

/** Steckbrief: Hersteller, Modell, Valetudo-Fassung. */
function ro_robotinfo($dev = 1, $force = false) {
    $dev = max(1, (int) $dev);
    $cache = ro_tmpdir() . '/info_' . $dev . '.json';
    $r = ro_robot($dev);
    /* Gruppe 28: beim T12 schreibt den Steckbrief nur der offene Reiter Test (miIO.info, ro_miot_diagnose()) - hier
     * nur lesen, nie fragen. */
    if ($r !== null && $r['typ'] === 'miot') {
        $c = is_file($cache) ? json_decode((string) @file_get_contents($cache), true) : null;
        return is_array($c) ? $c : array();
    }
    if (!$force && is_file($cache) && time() - filemtime($cache) < 3600) {
        $c = json_decode((string) @file_get_contents($cache), true);
        if (is_array($c)) { return $c; }
    }
    if ($r === null) { return array(); }
    $wurzel = 'http://' . $r['ip'] . ':' . $r['port'] . '/api/v2/';
    $a = @json_decode((string) ro_get($wurzel . 'robot', 2, $dev), true);
    $b = @json_decode((string) ro_get($wurzel . 'valetudo/version', 2, $dev), true);
    $out = array(
        'hersteller' => is_array($a) && isset($a['manufacturer']) ? (string) $a['manufacturer'] : '',
        'modell'     => is_array($a) && isset($a['modelName']) ? (string) $a['modelName'] : '',
        'valetudo'   => is_array($b) && isset($b['release']) ? (string) $b['release'] : '',
    );
    if (is_array($a)) { ro_write_json($cache, $out); }
    return $out;
}

/* ---------------- Lebenszeichen ---------------- */

/* ==================================================================
 * Warum ein messendes Plugin ein Lebenszeichen braucht
 * ==================================================================
 *
 * Ein virtueller Eingang behaelt seinen letzten Wert, bei MQTT mit Retain
 * sogar ueber jeden Neustart des Miniservers hinweg. Faellt der Cron-Lauf
 * aus, steht in Loxone weiter "in der Ladestation, Batterie 100 %". Das ist
 * KEINE fehlende Auskunft, sondern eine Falschaussage - und sie sieht aus
 * wie eine richtige.
 *
 * ts geht bei JEDEM Durchgang hinaus, auch unveraendert. Der ZAEHLER
 * beantwortet, was der Zeitstempel nicht kann: ein Raspberry ohne
 * Echtzeituhr springt beim ersten Zeitabgleich; ein Alter kann danach
 * negativ oder stundenlang sein, obwohl alles laeuft. Eine umlaufende Zahl
 * nicht.
 * ================================================================== */
function ro_lauf_lesen()
{
    $f = ro_tmpdir() . '/lauf.json';
    $d = is_file($f) ? (json_decode((string) @file_get_contents($f), true) ?: array()) : array();
    if (!is_array($d)) { $d = array(); }
    $d += array('ts' => 0, 'zaehler' => 0, 'ok' => 0, 'verspaetet' => array(), 'dauer_ms' => -1);
    // Nachbau 27.10.: dazu die in diesem Lauf ausgelassenen Roboter (Minutenbudget) und die Dauer der Abfragen.
    $v = array();
    foreach ((array) $d['verspaetet'] as $x) { if (is_numeric($x)) { $v[] = (int) $x; } }
    return array('ts' => (int) $d['ts'], 'zaehler' => (int) $d['zaehler'], 'ok' => (int) $d['ok'],
                 'verspaetet' => $v, 'dauer_ms' => (int) $d['dauer_ms']);
}
function ro_lauf_setzen($ok, $verspaetet = array(), $dauer_ms = -1)
{
    $a = ro_lauf_lesen();
    $neu = array('ts' => time(), 'zaehler' => ((int) $a['zaehler'] + 1) % 1000, 'ok' => $ok ? 1 : 0,
                 'verspaetet' => array_values(array_map('intval', (array) $verspaetet)), 'dauer_ms' => (int) $dauer_ms);
    ro_write_json(ro_tmpdir() . '/lauf.json', $neu);
    return $neu;
}
/** Alter des letzten Cron-Laufs in Sekunden; -1, wenn noch keiner lief. */
function ro_lauf_alter()
{
    $a = ro_lauf_lesen();
    return $a['ts'] > 0 ? max(0, time() - $a['ts']) : -1;
}

/* ---------------- MQTT ---------------- */

/**
 * Einen Wert fuer den UDP-Eingang des MQTT-Gateways unschaedlich machen.
 *
 * Das Gateway liest ZEILENWEISE. Ein Zeilenumbruch im Wert - aus einer
 * Fehlermeldung des Betriebssystems, einem Geraetenamen oder der Ausgabe
 * eines Systembefehls - zerlegt die Uebertragung, und aus den Bruchstuecken
 * bildet das Gateway erfundene Themen. Ein Tabulator schadet ebenso, weil
 * Leerzeichen Thema und Wert trennt.
 */
function ro_mqtt_wert_saeubern($v)
{
    $wert = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', (string) $v);
    return trim(preg_replace('/ {2,}/', ' ', $wert));
}

/**
 * Und dasselbe fuer das THEMA - das fehlte bis 1.0.14.
 *
 * Gemessen an einem Lauscher auf dem UDP-Eingang, nachdem eine Sicherung mit
 * "mqtt_topic": "saugrobo/x 1\npublish fremd/schalter 1" eingespielt war:
 *
 *   'publish saugrobo/x 1\npublish fremd/schalter 1/ok 0'
 *
 * Jedes Datagramm trug eine zweite publish-Zeile mit einem fremden Thema.
 * Ueber den Reiter MQTT war das nicht erreichbar - dort filtert das Formular -,
 * ueber eine zurueckgespielte Sicherung schon.
 */
function ro_mqtt_thema_saeubern($t)
{
    $t = preg_replace('#[^\w/\-]#', '', (string) $t);
    $t = trim((string) $t, '/');
    return $t !== '' ? $t : 'saugrobo';
}

/**
 * Welche Themen gehen ZURUECKBEHALTEN (retained) hinaus? Eine POSITIVLISTE.
 *
 * EINE Stelle fuer die Entscheidung: Sender, Thementabelle im Reiter MQTT
 * und die Deinstallation fragen dieselbe Funktion. Die Eintraege stehen in
 * der Feldtabelle (ro_felder(), Spalte 5, nur der Wert 1 zaehlt) und hier
 * fuer die Klartexte. Was in keiner der beiden Stellen steht, geht
 * FLUECHTIG hinaus.
 *
 * Bis 1.1.9 war es umgekehrt: ro_mqtt_retain_feld() gab fuer jeden Namen,
 * den die Feldtabelle nicht kannte, "retained" zurueck, und die vier
 * Klartexte standen fest auf retained - ein neues Thema waere still
 * zurueckbehalten worden (Bestandsliste Klasse E vom 19.09.2026). Am Sender
 * der Archive 1.1.4 bis 1.1.9 gemessen: je Roboter 40 Themen retained
 * (Pruefung-Saugroboter-Valetudo-1.1.10/themen_je_fassung.txt).
 *
 * Die Frage je Thema (Regeln/07, Entscheidungen vom 18. und 19.09.2026):
 * Wer sagt das - das Geraet, oder das Plugin ueber sich selbst? Und wird
 * der Wert allein durch den Lauf der Uhr falsch?
 *   ok            "Roboter erreichbar" - das Ergebnis der EIGENEN Abfrage,
 *                 also eine Aussage des Plugins ueber sich. Stirbt der
 *                 Minutenlauf, stuende die 1 nach jedem Neustart von Broker
 *                 oder Gateway wieder da. Nie retained.
 *   fehlertext,   regelmaessig LEER. Ein leerer Wert geht nie retained
 *   ereignistext  hinaus (er loeschte das Thema), also ersetzte nichts den
 *                 zurueckbehaltenen Text: "Rad blockiert" stand nach dem
 *                 Beheben weiter im Broker (in WSL gemessen,
 *                 Pruefung-Saugroboter-Valetudo-1.1.10, Fall R7).
 *   meldung       ebenso, und nach 24 Stunden allein durch die Uhr leer
 *                 (ro_meldung_lesen()).
 * Zurueckbehalten bleiben die Aussagen des GERAETS: Zustand, Fehlercode
 * und -schwere, Verbrauchsteile, Gesamtwerte, Anbauteile, Station, Stufen,
 * Ereigniszahl und -art, dazu die Freigaben aus der Konfiguration und der
 * Zustand als Klartext (status, nie leer).
 *
 * Preis: nach einem Neustart von Broker oder Gateway fehlen die
 * fluechtigen Themen, bis der naechste volle Satz hinausgeht (spaetestens
 * nach 30 Minuten, bin/cron.php). Die Altwerte der Vorfassungen raeumt
 * ro_mqtt_altlast() ab.
 */
function ro_mqtt_retain_liste()
{
    static $liste = null;
    if ($liste !== null) { return $liste; }
    $liste = array();
    foreach (ro_felder() as $name => $f) {
        if (ro_mqtt_ausgenommen($name)) { continue; }
        if (isset($f[5]) && $f[5] === 1) { $liste[strtolower($name)] = 1; }
    }
    // Von den vier Klartexten nur der Zustand - er ist nie leer.
    $liste['status'] = 1;
    return $liste;
}

/**
 * Die LANGFORM von sechs Themen - zusaetzlich zur Kurzform, mit demselben
 * Wert und derselben Retain-Regel.
 *
 * In einer bestehenden Anlage (Projektdatei gelesen am 25.09.2026,
 * Pruefung-Saugroboter-Valetudo-1.1.10/abnehmer_anlage.txt)
 * abonnieren sechs virtuelle Eingaenge diese Namen - saugrobo_batterie,
 * saugrobo_buerste_haupt, ... -, gesendet wurde aber seit mindestens 1.1.2
 * nur die Kurzform (batt, bhaupt, ...; am Sender gemessen, themen_je_fassung.txt).
 * An zwei der Eingaenge haengen Zustandsbausteine ("Wechsel Hauptbuerste in:",
 * "Wechsel Seitenbuerste in:"). Bestehende Namen werden nicht umbenannt
 * (Regeln/07); die Langform kommt DANEBEN und gilt fuer bestehende
 * Loxone-Vorlagen. Die eigene Importvorlage des Plugins traegt keine
 * MQTT-Namen (nur HTTP: ROBO_<FELD>, ;<FELD>=).
 *
 * Rueckgabe: langform => kurzform.
 */
function ro_mqtt_langform()
{
    return array('batterie' => 'batt', 'buerste_haupt' => 'bhaupt', 'buerste_seite' => 'bseite',
                 'dauer_gesamt' => 'dauerg', 'flaeche_gesamt' => 'flaecheg',
                 'material_warn' => 'matwarn');
}

/**
 * Geht dieses Thema (ohne Praefix, etwa "code") zurueckbehalten hinaus?
 *
 * DASS DER WEG DAS KANN, IST GEMESSEN - am Quelltext der Gegenstelle, nicht
 * geraten. LoxBerry-Kern, sbin/mqttgateway.pl (Zweig master, abgerufen
 * 05.09.2026):
 *
 *   Zeile 227   # "retain my/topic data" .... Publish a message with retain
 *   Zeile 293   if(lc($command) ne 'publish' and lc($command) ne 'retain' ...
 *   Zeile 354   } elsif($command eq 'retain') { ... $mqtt->retain(...) }
 *
 * UND EINE FALLE AUS DERSELBEN QUELLE, Zeile 360-364: ein retain mit LEEREM
 * Wert LOESCHT das Thema. $wert wird deshalb mitgegeben, wo er feststeht:
 * ein leerer Wert geht immer als publish hinaus.
 */
function ro_mqtt_retain($thema, $wert = null)
{
    if ($wert !== null && ro_mqtt_wert_saeubern($wert) === '') { return false; }
    // Die Langform folgt der Regel ihrer Kurzform (ro_mqtt_langform()).
    $lf = ro_mqtt_langform();
    if (isset($lf[(string) $thema])) { $thema = $lf[(string) $thema]; }
    $l = ro_mqtt_retain_liste();
    return isset($l[(string) $thema]);
}

/**
 * Eine Zeile fuer den UDP-Eingang bauen - EINE Stelle fuer publish und retain.
 *
 * Ein leerer Wert wird NIE retained gesendet (siehe oben): er wuerde das Thema
 * loeschen statt es zu setzen. In dem Fall geht die Zeile als publish hinaus,
 * und der virtuelle Eingang behaelt seinen letzten Wert.
 */
function ro_mqtt_zeile($retain, $thema, $wert)
{
    $w = ro_mqtt_wert_saeubern($wert);
    $befehl = ($retain && $w !== '') ? 'retain' : 'publish';
    return $befehl . ' ' . $thema . ' ' . $w;
}

/**
 * Ein UDP-Paket an den Gateway-Eingang.
 *
 * Mit stream_socket_client() statt socket_create(): die Erweiterung "sockets"
 * ist auf einem LoxBerry nicht garantiert geladen, und ein fehlendes
 * socket_create() ist KEIN abfangbarer Fehler, sondern ein fataler. Gemessen
 * mit PHP 8.4 ohne die Erweiterung:
 *
 *   Fatal error: Call to undefined function socket_create()   Rueckgabewert 255
 *
 * Im Cron, der nach /dev/null schreibt, saehe das niemand. Datenstroeme
 * gehoeren zum Kern.
 */
function ro_udp_senden($port, $zeilen)
{
    $fehler = 0; $text = '';
    $fp = @stream_socket_client('udp://127.0.0.1:' . (int) $port, $fehler, $text, 2);
    if ($fp === false) { return 0; }
    $n = 0;
    /* M4 (Durchgang 01.10.2026): mindestens 5 ms zwischen zwei Datagrammen -
     * auch ueber mehrere Aufrufe in einem Lauf (Roboter 1, Roboter 2,
     * Lebenszeichen). Der UDP-Eingang des Gateways verwirft am Geraet
     * stossweise 17-70 % (Regeln/07); ohne Pause gingen 104 Datagramme in
     * 49 ms hinaus, Median-Abstand 0,00 ms (MQTT-Pruefer Fall s16). Bauart
     * Fensterbilanz 0.12.9 / Marstek 1.1.17. */
    static $letzt = 0.0;
    foreach ((array) $zeilen as $z) {
        $warte = 0.005 - (microtime(true) - $letzt);
        if ($warte > 0) { usleep((int) ceil($warte * 1000000)); }
        if (@fwrite($fp, $z) !== false) { $n++; }
        $letzt = microtime(true);
    }
    @fclose($fp);
    return $n;
}

/** Der UDP-Eingangsport des Gateways aus der general.json - 0, wenn keiner da ist. */
function ro_mqtt_udpport()
{
    $p = ro_paths();
    if ($p['lbhome'] === '') { return 0; }
    $gen = @json_decode((string) @file_get_contents($p['general']), true);
    $udp = 0;
    if (isset($gen['Mqtt']['Udpinport'])) { $udp = (int) $gen['Mqtt']['Udpinport']; }
    if (!$udp && isset($gen['mqtt']['udpinport'])) { $udp = (int) $gen['mqtt']['udpinport']; }
    return ($udp > 0 && $udp <= 65535) ? $udp : 0;
}

/** Das Praefix eines Roboters: Roboter 1 behaelt die kurzen Themen. */
function ro_mqtt_praefix($wurzel, $dev = 1)
{
    return $wurzel . ((int) $dev > 1 ? '/' . (int) $dev : '');
}

/**
 * Die Themen, die frueher zurueckbehalten hinausgingen und es heute nicht
 * mehr tun. Die Liste ist die der Archive 1.1.4 bis 1.1.9, gemessen am
 * 25.09.2026 am Sender (Pruefung-Saugroboter-Valetudo-1.1.10,
 * themen_je_fassung.txt; 1.1.2 und 1.1.3 sandten nichts retained); abgezogen
 * wird, was heute noch in ro_mqtt_retain_liste() steht. Ihre Altwerte stehen
 * auf bestehenden Anlagen im Broker, bis jemand sie loescht - ein spaeteres
 * publish ersetzt einen zurueckbehaltenen Wert nicht.
 */
function ro_mqtt_frueher_behalten()
{
    $frueher = array(
        'ok', 'code', 'laedt', 'fehler', 'fstufe', 'fteil', 'flaeche', 'dauer',
        'flaecheg', 'dauerg', 'anzahlg', 'filter', 'filter2', 'bhaupt', 'bseite',
        'bseite2', 'sensor', 'raeder', 'mop', 'dockfilter', 'dockbuerste',
        'dockbehaelter', 'reiniger', 'matwarn', 'behaelter', 'wassertank', 'wischer',
        'dock', 'saugst', 'wasser', 'modus', 'event', 'evtyp', 'evmuell', 'audio',
        'push', 'status', 'fehlertext', 'ereignistext', 'meldung',
    );
    return array_values(array_diff($frueher, array_keys(ro_mqtt_retain_liste())));
}

/**
 * Alle Themen, die diese Linie je zurueckbehalten gesendet hat - fuer die
 * Deinstallation: die heutige Positivliste und die frueheren Eintraege.
 */
function ro_mqtt_leer_themen()
{
    $t = array();
    foreach (ro_mqtt_frueher_behalten() as $k) { $t[$k] = true; }
    foreach (array_keys(ro_mqtt_retain_liste()) as $k) { $t[$k] = true; }
    // Die Langform (seit 1.1.10, retained wie ihre Kurzform ausser batterie).
    foreach (array_keys(ro_mqtt_langform()) as $k) { $t[$k] = true; }
    ksort($t);
    return array_keys($t);
}

/**
 * Den Broker fragen, welche der Themen $themen er zurueckbehaelt - in EINER
 * Verbindung.
 *
 * Rueckgabe array('lage' => 'ok'|'unbekannt', 'belegt' => array(thema => true)).
 * 'ok' heisst: der Broker hat JEDES Abonnement bestaetigt; was dann nicht
 * unter 'belegt' steht, ist leer. 'unbekannt': er war nicht zu fragen
 * (keine Wurzel, keine Verbindung, Anmeldung abgewiesen, Abonnement
 * abgelehnt, keine Antwort) - das heisst NIE "nichts belegt".
 *
 * Warum ueberhaupt fragen: gesendet wird ueber den UDP-Eingang des Gateways,
 * und dort meldet sendto() auch fuer ein verworfenes Datagramm Erfolg. Am
 * Geraet gemessen (Regeln/07, "Ein Absender merkt nichts davon", Nachtraege
 * vom 19.09.2026): Beschattungswaechter 0.9.19 und KODI-NG 1.2.7 setzten
 * ihren Merker nach dem Senden, der Eingang verwarf, und der Altwert stand
 * weiter im Broker. Belegt ist das Abraeumen erst, wenn der Broker selbst
 * sagt, dass nichts mehr dasteht.
 *
 * MQTT 3.1.1 von Hand, nur CONNECT, SUBSCRIBE (QoS 0) und DISCONNECT - ohne
 * fremde Bibliothek; Bauart awm_mqtt_behalten_liste() aus AWM-Abfuhr 1.4.14
 * (dort aus Spotpreis-Tibber 0.9.19 und Beschattungswaechter 0.9.21). Die
 * Filter gehen in Paketen zu hoechstens 50 hinaus (die Deinstallation fragt
 * bis zu 360 Themen), und 'ok' verlangt fuer JEDES Paket ein SUBACK mit
 * dessen Paketkennung, so vielen Rueckgabebytes wie Filtern und keinem ab
 * 0x80. Die Anmeldung nimmt Brokeruser/Brokerpass aus der general.json
 * (Regeln/07, Abschnitt 2); das Kennwort steht nur im CONNECT-Paket, nie in
 * einem Protokoll und nie auf einer Kommandozeile.
 */
function ro_mqtt_behalten_liste(array $themen)
{
    $aus = array('lage' => 'unbekannt', 'belegt' => array());
    $soll = array();
    foreach ($themen as $t) {
        if ((string) $t !== '') { $soll[(string) $t] = true; }
    }
    if (!$soll) {
        $aus['lage'] = 'ok';
        return $aus;
    }
    $p = ro_paths();
    if ($p['lbhome'] === '' || !is_file($p['general'])) { return $aus; }
    $gen = json_decode((string) @file_get_contents($p['general']), true);
    if (!is_array($gen)) { return $aus; }
    $m = array();
    if (isset($gen['Mqtt']) && is_array($gen['Mqtt'])) { $m = $gen['Mqtt']; }
    elseif (isset($gen['mqtt']) && is_array($gen['mqtt'])) { $m = $gen['mqtt']; }
    if (!$m) { return $aus; }
    $hol = function ($gross, $klein) use ($m) {
        if (isset($m[$gross])) { return (string) $m[$gross]; }
        return isset($m[$klein]) ? (string) $m[$klein] : '';
    };
    $host = trim($hol('Brokerhost', 'brokerhost'));
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $hol('Brokerport', 'brokerport');
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $benutzer = $hol('Brokeruser', 'brokeruser');
    $kennwort = $hol('Brokerpass', 'brokerpass');

    $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 2);
    if (!$s) { return $aus; }
    stream_set_timeout($s, 1);

    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };
    /* Genau $n Bytes lesen oder null - bei Zeitablauf und Verbindungsende. */
    $lies = function ($n) use ($s) {
        $d = '';
        /* bis 1.1.26 ohne Frist: ein Broker, der ein Paket ankuendigt und nur tropfenweise liefert, hielt den Leser fest. Schweigt er ganz, greift schon stream_set_timeout(). */
        $lies_bis = microtime(true) + 5.0;
        while (strlen($d) < $n) {
            if (microtime(true) >= $lies_bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                $meta = stream_get_meta_data($s);
                if (!empty($meta['timed_out']) || !empty($meta['eof']) || feof($s)) { return null; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };
    /* Ein Paket: array(kopfbyte, rumpf) oder null. */
    $paket = function () use ($lies) {
        $k = $lies(1);
        if ($k === null) { return null; }
        $n = 0; $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };

    $flags = 0x02;                                  // saubere Sitzung
    $nutz = $zk('saugrueck' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;
        // Ein Kennwort ohne Benutzer laesst MQTT 3.1.1 nicht zu (Abschnitt
        // CONNECT, Kennwort-Merkmal).
        if ($kennwort !== '') { $flags |= 0x40; }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 10);
    if ($benutzer !== '') {
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    if (@fwrite($s, chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz) !== false) {
        $ack = $paket();
        // CONNACK mit Rueckgabe 0 - alles andere (etwa 5: Anmeldung
        // abgewiesen) heisst "nicht zu fragen".
        if ($ack !== null && ($ack[0] >> 4) === 2 && strlen($ack[1]) >= 2 && ord($ack[1][1]) === 0) {
            $pakete = array_chunk(array_keys($soll), 50);
            $kennung = 0;
            foreach ($pakete as $teil) {
                $kennung++;
                $sub = pack('n', $kennung);
                foreach ($teil as $t) { $sub .= $zk($t) . chr(0); }
                @fwrite($s, chr(0x82) . $laenge(strlen($sub)) . $sub);
            }
            $bestaetigt = 0;
            $ende = microtime(true) + 3.0;
            while (microtime(true) < $ende) {
                $pk = $paket();
                if ($pk === null) { break; }           // Zeitablauf: nichts mehr gekommen
                $art = $pk[0] >> 4;
                if ($art === 9) {
                    /* Hinter der Paketkennung je Filter ein Rueckgabebyte, in der
                       Reihenfolge des SUBSCRIBE mit dieser Kennung; ab 0x80 heisst
                       abgelehnt (etwa durch eine ACL). Danach schickt der Broker
                       nichts - ein abgelehntes oder unpassendes SUBACK waere sonst
                       "nichts belegt", und der Merker laege auf einer Antwort, die
                       keine war (in WSL gemessen, Pruefung-Saugroboter-Valetudo-1.1.10,
                       Faelle S3, S4, S7, S9, S11). Es zaehlt nicht, die Rueckfrage
                       endet "nicht zu fragen". */
                    $rc = (string) substr($pk[1], 2);
                    $nr = (strlen($pk[1]) >= 2) ? (int) unpack('n', substr($pk[1], 0, 2))[1] : 0;
                    if (!isset($pakete[$nr - 1]) || strlen($rc) !== count($pakete[$nr - 1])) { break; }
                    $abgelehnt = false;
                    for ($i = 0; $i < strlen($rc); $i++) {
                        if (ord($rc[$i]) >= 0x80) { $abgelehnt = true; }
                    }
                    if ($abgelehnt) { break; }
                    $bestaetigt++;
                    // Zurueckbehaltenes kommt unmittelbar nach dem SUBACK.
                    if ($bestaetigt >= count($pakete)) {
                        $ende = min($ende, microtime(true) + 1.0);
                    }
                } elseif ($art === 3 && strlen($pk[1]) >= 2) {
                    $tl = unpack('n', substr($pk[1], 0, 2));
                    $t = substr($pk[1], 2, $tl[1]);
                    $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
                    $wert = (string) substr($pk[1], $versatz);
                    if (isset($soll[$t]) && ($pk[0] & 1) && $wert !== '') {
                        $aus['belegt'][$t] = true;
                    }
                }
            }
            if ($bestaetigt >= count($pakete)) { $aus['lage'] = 'ok'; }
        }
        @fwrite($s, chr(0xE0) . chr(0));
    }
    fclose($s);
    return $aus;
}

/**
 * Welche Altwerte muessen in diesem Lauf noch abgeraeumt werden?
 *
 * Rueckgabe array('lage' => 'erledigt'|'belegt'|'unbekannt'|'aus',
 *                 'themen' => array(<thema ohne praefix>, ...)).
 *
 * Je Lauf, bis der Merker liegt:
 *   1. den Broker nach allen Themen aus ro_mqtt_frueher_behalten() fragen;
 *   2. keines belegt -> Merker schreiben, nichts abraeumen ('erledigt');
 *      einige belegt -> genau diese abraeumen, kein Merker ('belegt'); der
 *      Minutenlauf sendet dann VOLL (ro_mqtt_senden()), damit die
 *      leere retain-Nutzlast unmittelbar vor dem gueltigen Wert steht;
 *      nicht zu fragen -> alle, aber nur unmittelbar vor einem Wert, der
 *      ohnehin hinausgeht ('unbekannt'), KEIN Merker.
 * 'aus': MQTT ist ausgeschaltet oder es gibt keine Wurzel - dann wird nichts
 * gesendet und nichts gefragt.
 *
 * Ueber den UDP-Eingang gibt es keinen Merker auf den Sendeerfolg (Regeln/07,
 * Nachtrag 19.09.2026). Der Merker traegt die Kennung
 * "leer-bestaetigt <praefix>: <Themenliste>" - ein anderer Inhalt, ein
 * anderes Praefix, eine andere Liste gilt nicht, ebenso wenig ein Merker,
 * den eine Vorfassung angelegt haette. Er liegt je Roboter im Datenordner;
 * purge_installation raeumt ihn bei jedem Upgrade mit ab, dann wird genau
 * einmal nachgefragt. Bauart awm_mqtt_altlast() aus AWM-Abfuhr 1.4.13.
 */
function ro_mqtt_altlast($praefix, $dev = 1)
{
    static $cache = array();
    $praefix = (string) $praefix;
    if (isset($cache[$praefix])) { return $cache[$praefix]; }
    $cfg = ro_config();
    $p = ro_paths();
    if (empty($cfg['mqtt_enabled']) || $p['lbhome'] === '') {
        return $cache[$praefix] = array('lage' => 'aus', 'themen' => array());
    }
    $liste = ro_mqtt_frueher_behalten();
    $merker = ro_datadir() . '/.mqtt_altlast_geraeumt_' . max(1, (int) $dev);
    $kennung = 'leer-bestaetigt ' . $praefix . ': ' . implode(' ', $liste);
    if (is_file($merker) && trim((string) @file_get_contents($merker)) === $kennung) {
        return $cache[$praefix] = array('lage' => 'erledigt', 'themen' => array());
    }
    $voll = array();
    foreach ($liste as $t) { $voll[] = $praefix . '/' . $t; }
    $f = ro_mqtt_behalten_liste($voll);
    if ($f['lage'] === 'ok' && !$f['belegt']) {
        if (@file_put_contents($merker, $kennung . "\n") === false) {
            ro_log_if_changed('mqtt_merker', 'Der Merker ' . $merker . ' liess sich nicht schreiben - '
                . 'der Broker wird im naechsten Lauf wieder gefragt.');
        } else {
            ro_log('MQTT: unter ' . $praefix . '/ steht keines der ' . count($liste)
                . ' frueher zurueckbehaltenen Themen mehr im Broker (vom Broker bestaetigt).');
        }
        return $cache[$praefix] = array('lage' => 'erledigt', 'themen' => array());
    }
    if ($f['lage'] === 'ok') {
        $l = strlen($praefix) + 1;
        $t = array();
        foreach (array_keys($f['belegt']) as $v) { $t[] = substr($v, $l); }
        return $cache[$praefix] = array('lage' => 'belegt', 'themen' => $t);
    }
    ro_log_if_changed('mqtt_rueckfrage_' . max(1, (int) $dev), 'Der Broker liess sich nicht befragen, ob unter '
        . $praefix . '/ noch frueher zurueckbehaltene Werte stehen. Sie werden deshalb '
        . 'unmittelbar vor jedem Senden geloescht, bis der Broker antwortet.');
    return $cache[$praefix] = array('lage' => 'unbekannt', 'themen' => $liste);
}

/* Bis 1.1.11 stand hier ro_mqtt_altlast_offen() fuer den Minutenlauf. Seit
 * dem Durchgang vom 01.10.2026 (M2) wertet ro_mqtt_senden() ro_mqtt_altlast()
 * selbst aus: meldet der Broker noch einen Altwert, geht der Satz VOLL hinaus,
 * damit die Loeschung unmittelbar vor einem Wert steht (in WSL gemessen,
 * Pruefung-Saugroboter-Valetudo-1.1.10, Fall R10). */

/* ==================================================================
 * Abraeumen nach einem Wechsel (M3, Entscheidung Nr. 26 vom 01.10.2026)
 * ==================================================================
 *
 * Bis 1.1.11 blieben drei Arten retained Altwerte fuer immer im Broker
 * (MQTT-Pruefer, Faelle s04, s14/s15, s17):
 *   - nach einem Praefixwechsel die 41 Themen unter dem alten Praefix - auch
 *     nach der Deinstallation, die nur das eingestellte leerte;
 *   - die Themen eines ausgetragenen Roboters ("in der Ladestation, kein
 *     Fehler" nach jedem Gateway-Neustart);
 *   - beim Ausschalten von MQTT alles, was zuletzt gesendet war.
 * ro_config_speichern() merkt diese Faelle in data/plugins/<ordner>/
 * mqtt_raeumen.json vor (Praefix und Geraetenummern). Der Minutenlauf fragt
 * den Broker, sendet fuer jedes noch belegte Thema die leere retain-Nutzlast
 * ueber den UDP-Eingang und liest nach; die Vormerkung faellt erst, wenn der
 * Broker nichts mehr meldet. Laesst er sich nicht fragen, bleibt sie stehen
 * (eine Protokollzeile, bis es geht). Ist ein Praefix samt Geraet wieder in
 * Gebrauch, wird es nicht abgeraeumt. preupgrade/postupgrade tragen die Datei
 * ueber das Update; die Deinstallation leert auch die vorgemerkten Praefixe.
 */
function ro_mqtt_vormerk_datei()
{
    return ro_datadir() . '/mqtt_raeumen.json';
}

/** Die Vormerkungen: Liste von array('praefix' => .., 'devs' => array(..), 'seit' => ts). */
function ro_mqtt_vormerkungen()
{
    $f = ro_mqtt_vormerk_datei();
    if (!is_file($f)) { return array(); }
    $d = json_decode((string) @file_get_contents($f), true);
    $aus = array();
    foreach ((is_array($d) && isset($d['eintraege']) && is_array($d['eintraege'])) ? $d['eintraege'] : array() as $e) {
        if (!is_array($e) || !isset($e['praefix'], $e['devs']) || !is_string($e['praefix']) || !is_array($e['devs'])) {
            continue;
        }
        $pr = ro_mqtt_thema_saeubern($e['praefix']);
        $devs = array();
        foreach ($e['devs'] as $dv) {
            if (is_int($dv) && $dv >= 1 && $dv <= 9) { $devs[] = $dv; }
        }
        if ($devs && $pr === $e['praefix']) {
            $aus[] = array('praefix' => $pr, 'devs' => array_values(array_unique($devs)),
                           'seit' => isset($e['seit']) ? (int) $e['seit'] : 0);
        }
    }
    return $aus;
}

/**
 * Die Vormerkungen unter einer Sperre aendern: $fn bekommt die Liste und gibt
 * die neue zurueck. Oberflaeche und Minutenlauf schreiben beide - ohne Sperre
 * verloere einer die Aenderung des anderen.
 */
function ro_mqtt_vormerk_aendern($fn)
{
    $f = ro_mqtt_vormerk_datei();
    $fh = @fopen($f . '.sperre', 'c');
    if ($fh === false || !@flock($fh, LOCK_EX)) {
        if (is_resource($fh)) { fclose($fh); }
        ro_log_if_changed('mqtt_vormerk', 'Die Vormerkung zum Abraeumen (' . $f . ') liess sich nicht sperren.');
        return false;
    }
    $neu = $fn(ro_mqtt_vormerkungen());
    if (!$neu) {
        @unlink($f);
        $ok = !is_file($f);
    } else {
        $ok = ro_write_atomic($f, (string) json_encode(array('eintraege' => array_values($neu))), 0644);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    if (!$ok) {
        ro_log_if_changed('mqtt_vormerk', 'Die Vormerkung zum Abraeumen (' . $f . ') liess sich nicht schreiben.');
    }
    return $ok;
}

/** Praefix und Geraete zum Abraeumen vormerken (zusammengefasst je Praefix). */
function ro_mqtt_vormerken($praefix, array $devs, $grund)
{
    $praefix = ro_mqtt_thema_saeubern($praefix);
    $devs = array_values(array_filter(array_map('intval', $devs), function ($d) { return $d >= 1 && $d <= 9; }));
    if (!$devs) { return true; }
    $ok = ro_mqtt_vormerk_aendern(function ($liste) use ($praefix, $devs) {
        foreach ($liste as $i => $e) {
            if ($e['praefix'] === $praefix) {
                $liste[$i]['devs'] = array_values(array_unique(array_merge($e['devs'], $devs)));
                return $liste;
            }
        }
        $liste[] = array('praefix' => $praefix, 'devs' => $devs, 'seit' => time());
        return $liste;
    });
    if ($ok) {
        ro_log('MQTT: ' . $grund . ' - die zurueckbehaltenen Themen unter ' . $praefix . '/ (Roboter '
            . implode(', ', $devs) . ') sind zum Abraeumen vorgemerkt; der Minutenlauf leert sie und liest beim Broker nach.');
    }
    return $ok;
}

/** Was hat sich zwischen zwei Konfigurationen fuer MQTT geaendert? (aus ro_config_speichern) */
function ro_mqtt_wechsel_vormerken($alt, $neu)
{
    if (!is_array($alt) || empty($alt['mqtt_enabled'])) { return; }
    $ab = ro_mqtt_thema_saeubern(isset($alt['mqtt_topic']) && is_string($alt['mqtt_topic']) ? $alt['mqtt_topic'] : '');
    $nb = ro_mqtt_thema_saeubern(isset($neu['mqtt_topic']) && is_string($neu['mqtt_topic']) ? $neu['mqtt_topic'] : '');
    $alt_dev = array_keys(ro_robots_aus($alt));
    if (!$alt_dev) { $alt_dev = array(1); }
    if (empty($neu['mqtt_enabled'])) {
        ro_mqtt_vormerken($ab, $alt_dev, 'MQTT ausgeschaltet');
        return;
    }
    if ($ab !== $nb) {
        ro_mqtt_vormerken($ab, $alt_dev, 'Themenpraefix gewechselt (' . $ab . ' -> ' . $nb . ')');
        return;
    }
    $weg = array_values(array_diff($alt_dev, array_keys(ro_robots_aus($neu))));
    if ($weg) {
        ro_mqtt_vormerken($ab, $weg, 'Roboter ausgetragen');
    }
}

/**
 * Minutenlauf: die Vormerkungen abraeumen, mit Nachlesen beim Broker. Laeuft
 * auch bei ausgeschaltetem MQTT (genau dann gibt es etwas zu raeumen).
 */
function ro_mqtt_raeumen_vorgemerkt()
{
    $liste = ro_mqtt_vormerkungen();
    if (!$liste) { return; }
    $cfg = ro_config();
    $basis = ro_mqtt_thema_saeubern($cfg['mqtt_topic']);
    $aktiv = !empty($cfg['mqtt_enabled']) ? array_keys(ro_robots()) : array();
    $udp = ro_mqtt_udpport();
    $erledigt = array();          // praefix => array(dev => true)
    foreach ($liste as $e) {
        $devs = array();
        foreach ($e['devs'] as $d) {
            if ($e['praefix'] === $basis && in_array($d, $aktiv, true)) {
                $erledigt[$e['praefix']][$d] = true;    // wieder in Gebrauch: nicht abraeumen
                continue;
            }
            $devs[] = $d;
        }
        if (!$devs) { continue; }
        $themen = array();
        foreach ($devs as $d) {
            foreach (ro_mqtt_leer_themen() as $t) { $themen[] = ro_mqtt_praefix($e['praefix'], $d) . '/' . $t; }
        }
        $f = ro_mqtt_behalten_liste($themen);
        if ($f['lage'] !== 'ok') {
            ro_log_if_changed('mqtt_raeumen_' . $e['praefix'], 'Der Broker liess sich nicht befragen - die '
                . 'zurueckbehaltenen Themen unter ' . $e['praefix'] . '/ bleiben vorgemerkt.');
            continue;
        }
        if ($f['belegt']) {
            if (!$udp) {
                ro_log_if_changed('mqtt_raeumen_' . $e['praefix'], 'Kein UDP-Eingang des Gateways in der '
                    . 'general.json - die Themen unter ' . $e['praefix'] . '/ bleiben vorgemerkt.');
                continue;
            }
            $zeilen = array();
            foreach (array_keys($f['belegt']) as $t) { $zeilen[] = 'retain ' . $t . ' '; }
            ro_udp_senden($udp, $zeilen);
            usleep(300000);     // dem Gateway Zeit bis zum Broker lassen
            $n = count($zeilen);
            $f = ro_mqtt_behalten_liste(array_keys($f['belegt']));
            if ($f['lage'] !== 'ok' || $f['belegt']) {
                ro_log_if_changed('mqtt_raeumen_' . $e['praefix'], 'MQTT: unter ' . $e['praefix'] . '/ '
                    . ($f['lage'] === 'ok' ? 'stehen nach dem Leeren noch ' . count($f['belegt']) . ' Themen'
                                            : 'liess sich das Leeren nicht nachlesen')
                    . ' - neuer Versuch im naechsten Lauf.');
                continue;
            }
            ro_log('MQTT: unter ' . $e['praefix'] . '/ ' . $n . ' zurueckbehaltene Themen geleert (vom Broker bestaetigt).');
        } else {
            ro_log('MQTT: unter ' . $e['praefix'] . '/ steht (Roboter ' . implode(', ', $devs)
                . ') nichts mehr zurueckbehalten - vom Broker bestaetigt.');
        }
        foreach ($devs as $d) { $erledigt[$e['praefix']][$d] = true; }
    }
    if (!$erledigt) { return; }
    ro_mqtt_vormerk_aendern(function ($l) use ($erledigt) {
        $aus = array();
        foreach ($l as $e) {
            $rest = array();
            foreach ($e['devs'] as $d) {
                if (!isset($erledigt[$e['praefix']][$d])) { $rest[] = $d; }
            }
            if ($rest) { $e['devs'] = $rest; $aus[] = $e; }
        }
        return $aus;
    });
}

/**
 * M5 (Durchgang 01.10.2026): die Abo-Datei des MQTT-Gateways,
 * config/plugins/<ordner>/mqtt_subscriptions.cfg, mit <praefix>/#. Das
 * Gateway V1 liest sie selbst, beim Start und bei jeder Aenderung (Regeln/07,
 * am Geraet belegt an Midea2Lox). Mitgeliefert wird saugrobo/#; ein anderes
 * Praefix fuehren Minutenlauf und Speichern nach (Bauform ap_abo_datei() aus
 * APC-UPS 1.2.17). Bis 1.1.11 gab es keine Datei: unter V1 kam ohne
 * Handeintrag nichts an, und nach einem Praefixwechsel zeigte das Hand-Abo ins
 * Leere (MQTT-Pruefer Fall 6). Rueckgabe: array(Pfad, traegt das Abo).
 */
function ro_abo_datei($praefix, $schreiben = false)
{
    $p = ro_paths();
    if ($p['lbhome'] === '') { return array('', false); }
    $pfad = dirname($p['config']) . '/mqtt_subscriptions.cfg';
    $soll = $praefix . '/#';
    $roh = is_readable($pfad) ? (string) @file_get_contents($pfad) : '';
    $da = in_array($soll, array_map('trim', preg_split('/\r?\n/', $roh)), true);
    if ($schreiben && ro_wert_pruefen('mqtt_topic', $praefix) === '' && $roh !== $soll . "\n"
        && is_dir(dirname($pfad))) {
        if (ro_write_atomic($pfad, $soll . "\n", 0644)) {
            ro_log('MQTT: Abo-Datei des Gateways auf ' . $soll . ' gesetzt (' . $pfad . ').');
            $da = true;
        } else {
            ro_log_if_changed('mqtt_abo', 'Die Abo-Datei ' . $pfad . ' liess sich nicht schreiben.');
        }
    }
    return array($pfad, $da);
}

/**
 * Aus der Deinstallation (bin/cron.php --mqtt-leeren): die zurueckbehaltenen
 * Themen der Linie leeren - unter dem eingestellten Praefix, Roboter 1 bis 9.
 *
 * Der Weg ist derselbe wie beim Senden - der UDP-Eingang des Gateways,
 * "retain <thema> " mit leerer Nutzlast (am Geraet belegt: die leere
 * Nachricht geht als Loeschung an den Broker, Regeln/07, Nachtraege vom
 * 19.09.2026). VOR der ersten Runde und nach jeder wird der Broker gefragt
 * (ro_mqtt_behalten_liste()); hinaus geht nur, was dort noch steht,
 * hoechstens $runden Runden. Ist der Broker nicht zu fragen, gehen die
 * Themen der EINGERICHTETEN Roboter in jeder Runde hinaus, und die Ausgabe
 * sagt, dass nicht nachgelesen wurde - der Eingang verwirft unter Last
 * Datagramme (Regeln/07), ein blosses Senden ist kein Beleg.
 *
 * Bis 1.1.9 raeumte die Deinstallation nichts ab und sagte nur, es koennten
 * Werte stehen bleiben (in WSL gemessen, Pruefung-Saugroboter-Valetudo-1.1.10,
 * Faelle U1 bis U8). Bauart awm_mqtt_leeren() aus AWM-Abfuhr 1.4.13.
 *
 * Der Aufrufer schaltet die Selbstheilung der Konfiguration ab; diese
 * Funktion schreibt weder Protokoll noch Datei. Ausgabe im Format der
 * Hakenskripte (<OK>/<INFO>/<WARNING>). Rueckgabe 0 geleert oder nicht
 * nachpruefbar, 1 es steht noch etwas bzw. der Eingang war nicht
 * erreichbar, 2 nicht moeglich.
 */
function ro_mqtt_leeren($runden = 3, $pause = 1.0)
{
    $cfg = ro_config();
    $basis = ro_mqtt_thema_saeubern($cfg['mqtt_topic']);
    $udpport = ro_mqtt_udpport();
    if (!$udpport) {
        echo "<INFO> MQTT: in der general.json steht kein UDP-Eingangsport des Gateways - "
           . "zurueckbehaltene Themen unter " . $basis . "/ wurden nicht geleert.\n";
        return 2;
    }
    $geraete = array_keys(ro_robots());
    if (!$geraete) { $geraete = array(1); }
    /* M3 (Durchgang 01.10.2026): auch die vorgemerkten Praefixe - ein altes
     * Praefix stand bis 1.1.11 nach der Deinstallation weiter im Broker
     * (MQTT-Pruefer Fall s17: 41 Themen unter saugrobo/ bei Praefix rob3). */
    $basen = array($basis => $geraete);
    foreach (ro_mqtt_vormerkungen() as $e) {
        $basen[$e['praefix']] = array_values(array_unique(array_merge(
            isset($basen[$e['praefix']]) ? $basen[$e['praefix']] : array(), $e['devs'])));
    }
    $alle = array();
    $eingerichtet = array();
    foreach ($basen as $b => $bdevs) {
        for ($k = 1; $k <= 9; $k++) {
            $pr = ro_mqtt_praefix($b, $k);
            foreach (ro_mqtt_leer_themen() as $t) {
                $alle[] = $pr . '/' . $t;
                if (in_array($k, $bdevs, true)) { $eingerichtet[] = $pr . '/' . $t; }
            }
        }
    }
    $basis = implode('/, ', array_keys($basen));
    $n = count($alle);
    $f = ro_mqtt_behalten_liste($alle);
    $nachgelesen = ($f['lage'] === 'ok');
    $offen = $nachgelesen ? array_keys($f['belegt']) : $eingerichtet;
    if ($nachgelesen && !$offen) {
        echo "<OK> MQTT: der Broker bestaetigt: keines der " . $n . " Themen unter " . $basis
           . "/ (Roboter 1 bis 9) steht zurueckbehalten - nichts zu leeren.\n";
        return 0;
    }
    $strom = @stream_socket_client('udp://127.0.0.1:' . (int) $udpport, $errno, $errstr, 2);
    if (!$strom) {
        echo "<WARNING> MQTT: der UDP-Eingang des Gateways war nicht erreichbar - "
           . "zurueckbehaltene Themen unter " . $basis . "/ wurden nicht geleert.\n";
        return 1;
    }
    $zu_leeren = count($offen);
    $datagramme = 0;
    for ($r = 1; $r <= max(1, (int) $runden) && $offen; $r++) {
        if ($r > 1) { usleep((int) ($pause * 1000000)); }
        foreach ($offen as $t) {
            // Ein Leerzeichen hinter dem Thema, sonst keine Nutzlast: die
            // Form, die das Gateway als Loeschung liest. M4: 5 ms Pause.
            if ($datagramme > 0) { usleep(5000); }
            @fwrite($strom, 'retain ' . $t . ' ');
            $datagramme++;
        }
        usleep(300000);     // dem Gateway Zeit bis zum Broker lassen
        $f = ro_mqtt_behalten_liste($offen);
        if ($f['lage'] === 'ok') {
            $nachgelesen = true;
            $offen = array_keys($f['belegt']);
        } else {
            $nachgelesen = false;
        }
    }
    fclose($strom);
    echo "<INFO> MQTT: " . $zu_leeren . " von " . $n . " Themen unter " . $basis . "/ mit leerer "
       . "Nutzlast an den UDP-Eingang " . (int) $udpport . " des Gateways gesendet ("
       . $datagramme . " Datagramme).\n";
    if ($nachgelesen && !$offen) {
        echo "<OK> MQTT: der Broker bestaetigt: keines der " . $n . " Themen steht mehr "
           . "zurueckbehalten.\n";
        return 0;
    }
    if ($nachgelesen) {
        echo "<WARNING> MQTT: " . count($offen) . " Themen stehen noch zurueckbehalten im Broker ("
           . implode(', ', array_slice($offen, 0, 5)) . (count($offen) > 5 ? ', ...' : '')
           . "). Von Hand: mosquitto_pub -r -n -t <thema>\n";
        return 1;
    }
    echo "<INFO> MQTT: der Broker liess sich nicht befragen - nicht nachgelesen. Der UDP-Eingang "
       . "verwirft unter Last Datagramme; was stehen bleibt, laesst sich mit "
       . "mosquitto_pub -r -n -t <thema> von Hand loeschen. Geleert wurden nur die Themen "
       . "der eingerichteten Roboter (" . implode(', ', $geraete) . ").\n";
    return 0;
}

/**
 * Den Zustand eines Roboters veroeffentlichen.
 *
 * M1 (Durchgang 01.10.2026, Entscheidung Nr. 28): Ist der Roboter nicht
 * erreichbar, gehen nur ok (0), code (8, FLUECHTIG - die benannte Ausnahme
 * fuer die Schwellwertschalter an saugrobo_code), die Werte, die das Plugin
 * selbst bildet (ann, audio, push, ptest, meldung), und das Lebenszeichen
 * hinaus; die Geraetewerte gar nicht - der Broker behaelt den letzten
 * gemessenen Stand, und das Gateway reicht keinen Platzhalter weiter. Bis
 * 1.1.11 gingen 50 Platzhalter fluechtig hinaus (batt 0, fehler 0, laedt 0,
 * ...; MQTT-Pruefer Fall s07). Bei einem Teilausfall wird die betroffene
 * Gruppe nicht gesendet (Fall s09).
 *
 * M2/M4: gesendet wird gegen das zuletzt GESENDETE Abbild
 * (/tmp/<ordner>/mqtt_gesendet_N.json, mit Praefix): nur geaenderte Werte,
 * ok in jedem Lauf, alle 30 Minuten der volle Satz (Entscheidung Nr. 26,
 * sinngemaess Raumklima). Ein anderes Praefix, ein fehlendes Abbild (jedes
 * Speichern leert es, MQTT aus verwirft es) oder ein Altwert im Broker
 * (ro_mqtt_altlast()) erzwingt den vollen Satz - bis 1.1.11 kamen nach einem
 * Praefixwechsel bis zu 30 min KEINE Zustaende unter dem neuen Praefix
 * (MQTT-Pruefer Faelle s04, s06), und jede einzelne Aenderung schickte alle
 * 52 Themen.
 *
 * Die Altwerte frueher zurueckbehaltener Themen werden abgeraeumt, solange
 * der Broker sie haelt (ro_mqtt_altlast()): die leere retain-Nutzlast geht
 * UNMITTELBAR vor dem gueltigen Wert hinaus.
 *
 * Rueckgabe: Zahl der gesendeten Datagramme.
 */
function ro_mqtt_senden($st, $dev = 1, $voll = false) {
    $cfg = ro_config();
    if (empty($cfg['mqtt_enabled'])) { return 0; }
    $udp = ro_mqtt_udpport();
    if (!$udp) { return 0; }
    if ($st === null) { $st = ro_state($dev); }
    $wurzel = ro_mqtt_thema_saeubern($cfg['mqtt_topic']);
    $prefix = ro_mqtt_praefix($wurzel, $dev);
    ro_praefix_haus_melden($cfg);   // 1.1.46: Praefix im gemeinsamen Bereich? melden, nicht anhalten
    $werte = ro_mqtt_auswahl($st, $dev);
    $platz = ro_mqtt_platzhalter($st);
    $af = ro_tmpdir() . '/mqtt_gesendet_' . (int) $dev . '.json';
    $abbild = is_file($af) ? json_decode((string) @file_get_contents($af), true) : null;
    $gilt = is_array($abbild) && isset($abbild['praefix'], $abbild['werte'], $abbild['voll'])
            && $abbild['praefix'] === $prefix && is_array($abbild['werte']);
    if (!$gilt || time() - (int) $abbild['voll'] >= 1800 || (int) $abbild['voll'] > time()) { $voll = true; }
    $alt = ro_mqtt_altlast($prefix, $dev);
    if ($alt['lage'] === 'belegt') { $voll = true; }
    $raeumen = array_flip($alt['themen']);
    $gesendet = $gilt ? $abbild['werte'] : array();
    /* 1.1.37: ein frueher GESENDETER Wert der Reinigungsbilanz ausserhalb des Feldbereichs (Befund 12.11.2026: retained
     * saugrobo/dauer 29901010) wird durch -1 ersetzt, auch wenn das Thema in diesem Lauf sonst nicht hinausginge
     * (Ausfall, Teilausfall der Statistik) - sonst bliebe er im Broker stehen, bis die naechste Messung gelingt.
     * Geht das Thema ohnehin hinaus, entscheidet der Vergleich unten gegen das gesendete Abbild. */
    foreach (ro_bilanz_gespeichert(array_intersect_key($gesendet, ro_bilanz_grenzen())) as $k => $v) {
        if (!array_key_exists($k, $werte) && $v === -1 && (string) $gesendet[$k] !== '-1' && (string) $gesendet[$k] !== '-1.0') {
            $werte[$k] = ro_feldwert(strtoupper($k), array($k => -1, 'dev' => (int) $dev));
        }
    }
    $zeilen = array();
    foreach ($werte as $k => $v) {
        $w = ro_mqtt_wert_saeubern($v);
        if (!$voll && $k !== 'ok' && array_key_exists($k, $gesendet) && (string) $gesendet[$k] === $w) {
            continue;
        }
        if (isset($raeumen[$k])) {
            // Ein Leerzeichen hinter dem Thema, sonst keine Nutzlast: die
            // Form, die das Gateway als Loeschung liest.
            $zeilen[] = 'retain ' . $prefix . '/' . $k . ' ';
        }
        $zeilen[] = ro_mqtt_zeile(ro_mqtt_retain($k, $v) && !isset($platz[$k]), $prefix . '/' . $k, $v);
        $gesendet[$k] = $w;
    }
    /* Gruppe 28 (1.1.23, N3): der Xiaomi-Treiber kennt keine Ereignisse (sie gehen nicht hinaus). Die
     * zurueckbehaltenen Ereignisthemen eines frueheren Valetudo-Roboters derselben Nummer werden EINMAL im Broker
     * geloescht (leere retain-Nutzlast), statt fuer immer stehen zu bleiben; gemerkt im Abbild als ''. */
    if (isset($st['typ']) && $st['typ'] === 'miot' && (int) $st['ok'] === 1) {
        foreach (array('event', 'evtyp', 'evmuell') as $k) {
            if (array_key_exists($k, $gesendet) && (string) $gesendet[$k] === '') { continue; }
            $zeilen[] = 'retain ' . $prefix . '/' . $k . ' ';
            $gesendet[$k] = '';
        }
    }
    $n = $zeilen ? ro_udp_senden($udp, $zeilen) : 0;
    ro_write_json($af, array('praefix' => $prefix, 'werte' => $gesendet,
        'voll' => $voll ? time() : (int) $abbild['voll']));
    return $n;
}

/**
 * Sofort senden (robo.php ?ptest=1): die geaenderten Werte, ohne Lebenszeichen -
 * das sagt etwas ueber den Minutenlauf.
 */
function ro_mqtt_publish($st = null, $dev = 1) {
    return ro_mqtt_senden($st, $dev, false);
}

/** M1: Was ein Roboter in diesem Zustand ueber MQTT sendet - Thema => Wert. */
function ro_mqtt_auswahl($st, $dev = 1)
{
    $m = ro_mqtt_werte($st, $dev);
    if (!isset($st['ok']) || (int) $st['ok'] !== 1) {
        $aus = array('ok' => 0, 'code' => 8);
        foreach (ro_mqtt_eigene() as $k) {
            if (array_key_exists($k, $m)) { $aus[$k] = $m[$k]; }
        }
        return $aus;
    }
    foreach (ro_mqtt_teil_weg($st) as $k => $_) { unset($m[$k]); }
    return $m;
}

/** Die Themen, die das Plugin selbst bildet - sie gelten auch bei einem Ausfall. */
function ro_mqtt_eigene()
{
    return array('ann', 'audio', 'push', 'ptest', 'meldung');
}

/** M1, Teilausfall: die Themen der Gruppen, die dieser Abruf nicht gelesen hat. */
function ro_mqtt_teil_weg($st)
{
    $aus = array();
    $teil = (isset($st['teil_ok']) && is_array($st['teil_ok'])) ? $st['teil_ok'] : array();
    $gruppen = array(
        'statistik' => array('flaeche', 'dauer'),
        'gesamt'    => array('flaecheg', 'dauerg', 'anzahlg'),
        'verbrauch' => array('filter', 'filter2', 'bhaupt', 'bseite', 'bseite2', 'sensor', 'raeder', 'mop',
                           'dockfilter', 'dockbuerste', 'dockbehaelter', 'reiniger', 'matwarn'),
    );
    foreach ($gruppen as $g => $themen) {
        if (empty($teil[$g])) {
            foreach ($themen as $t) { $aus[$t] = true; }
        }
    }
    if (empty($st['evlesbar'])) {
        foreach (array('event', 'evtyp', 'evmuell', 'ereignistext') as $t) { $aus[$t] = true; }
    }
    foreach (ro_mqtt_langform() as $lang => $kurz) {
        if (isset($aus[$kurz])) { $aus[$lang] = true; }
    }
    return $aus;
}

/**
 * Welche Themen tragen in diesem Zustand einen Platzhalter? Seit M1 nur noch
 * code bei einem Ausfall - er geht FLUECHTIG hinaus. Alle anderen Werte eines
 * nicht gelesenen Geraets werden gar nicht gesendet (ro_mqtt_auswahl()).
 */
function ro_mqtt_platzhalter($st)
{
    if (!isset($st['ok']) || (int) $st['ok'] !== 1) {
        return array('code' => true);
    }
    return array();
}

/**
 * NUR das Lebenszeichen - ohne die Werte.
 *
 * Es geht bei JEDEM Cron-Durchgang hinaus, auch wenn sich nichts geaendert
 * hat: der Doppelt-senden-Filter wird fuer diese drei Themen uebergangen.
 * M4 (Durchgang 01.10.2026): EINMAL je Lauf, nicht je Roboter - bis 1.1.11
 * ging es bei zwei Robotern doppelt hinaus (MQTT-Pruefer Fall s13).
 * Sonst faellt bei einem Roboter, der eine Woche in der Ladestation steht,
 * genau das Zeichen aus, das sagen soll, dass das Plugin noch lebt.
 */
function ro_mqtt_lebenszeichen()
{
    $cfg = ro_config();
    if (empty($cfg['mqtt_enabled'])) { return 0; }
    $udp = ro_mqtt_udpport();
    if (!$udp) { return 0; }
    $wurzel = ro_mqtt_thema_saeubern($cfg['mqtt_topic']);
    $lauf = ro_lauf_lesen();
    return ro_udp_senden($udp, array(
        'publish ' . $wurzel . '/status/ok ' . (int) $lauf['ok'],
        'publish ' . $wurzel . '/status/ts ' . (int) $lauf['ts'],
        'publish ' . $wurzel . '/status/zaehler ' . (int) $lauf['zaehler'],
    ));
}

/**
 * ALLE Themen, die dieses Plugin veroeffentlicht - mit Bedeutung und Retain.
 *
 * Bis 1.1.3 baute die Tabelle im Reiter MQTT ihre Zeilen selbst, aus der
 * vollen Feldliste. Der Sender nahm ALTER und ZAEHLER aus. Die Tabelle nannte
 * deshalb zwei Themen, die es nie gab (gemessen: 48 gelistet, 46 gesendet).
 * Jetzt gibt es EINE Liste, und die Pruefzeile im Reiter Test haelt sie gegen
 * das, was der Sender wirklich bildet. Die Spalte Retain fragt dieselbe
 * Positivliste wie der Sender (ro_mqtt_retain()).
 *
 * Rueckgabe: thema => array('bedeutung' => ..., 'retain' => 0|1)
 */
function ro_mqtt_themen($praefix = null, $dev = 1)
{
    $wurzel = ro_mqtt_thema_saeubern($praefix === null ? ro_config()['mqtt_topic'] : $praefix);
    $prefix = ro_mqtt_praefix($wurzel, $dev);
    $aus = array(
        // Das Lebenszeichen haengt an der WURZEL und ist nie retained.
        $wurzel . '/status/ok'      => array('bedeutung' => ro_t('MQTT.T_OK'), 'retain' => 0),
        $wurzel . '/status/ts'      => array('bedeutung' => ro_t('MQTT.T_TS'), 'retain' => 0),
        $wurzel . '/status/zaehler' => array('bedeutung' => ro_t('MQTT.T_ZAEHLER'), 'retain' => 0),
    );
    foreach (ro_felder() as $name => $f) {
        if (ro_mqtt_ausgenommen($name)) { continue; }
        $k = strtolower($name);
        $aus[$prefix . '/' . $k] = array(
            'bedeutung' => $f[4] . ($f[3] !== '' ? ' [' . $f[3] . ']' : ''),
            'retain' => ro_mqtt_retain($k) ? 1 : 0,
        );
    }
    foreach (array('status' => 'MQTT.T_STATUSTEXT', 'fehlertext' => 'MQTT.T_FEHLERTEXT',
                   'ereignistext' => 'MQTT.T_EREIGNISTEXT', 'meldung' => 'MQTT.T_MELDUNG') as $k => $s) {
        $aus[$prefix . '/' . $k] = array('bedeutung' => ro_t($s), 'retain' => ro_mqtt_retain($k) ? 1 : 0);
    }
    $felder = ro_felder();
    foreach (ro_mqtt_langform() as $lang => $kurz) {
        $f = $felder[strtoupper($kurz)];
        $aus[$prefix . '/' . $lang] = array(
            // Gruppe 2 (1.1.22, E12): die Langform nur fuer Vorlagen vor 1.1.10 - nicht neu anlegen.
            'bedeutung' => $f[4] . ($f[3] !== '' ? ' [' . $f[3] . ']' : '') . ' = ' . $prefix . '/' . $kurz
                         . ' – ' . ro_t('MQTT.LANGFORM_ALT'),
            'retain' => ro_mqtt_retain($lang) ? 1 : 0,
        );
    }
    return $aus;
}

/**
 * Was ueber MQTT hinausgeht - EINE Liste, damit HTTP und MQTT nicht
 * auseinanderlaufen.
 *
 * ALTER und ZAEHLER sind ausgenommen, und das ist kein Versehen:
 *
 *   1. Ueber MQTT gibt es kein "Alter", nur einen Zeitstempel - und daraus
 *      rechnet Loxone KEIN Alter (Loxone rechnet in Ortszeit, ts ist UTC;
 *      Gruppe 1, E9/E10). Die Ausfallerkennung nimmt <praefix>/status/zaehler
 *      (Gruppe 2, 1.1.22; Entwurf sv 2.4).
 *   2. Vor allem aber: diese Liste ist auch die SIGNATUR des Cron-Laufs.
 *      Steht ALTER darin, aendert sie sich jede Sekunde, der
 *      Doppelt-senden-Filter greift nie, und der Cron schickt jede Minute
 *      alle Themen. Gemessen war genau das der Fall: 48 Datagramme im
 *      zweiten Lauf, obwohl sich am Roboter nichts geruehrt hatte.
 *
 * Das Lebenszeichen geht stattdessen unter <praefix>/status/ hinaus, und
 * zwar bei JEDEM Durchgang - siehe ro_mqtt_lebenszeichen().
 */
/**
 * Welche Felder gehen ueber MQTT NICHT hinaus?
 *
 * Bis 1.1.3 stand diese Entscheidung nur im Sender; die Themen-Tabelle im
 * Reiter MQTT lief ueber die volle Feldliste und nannte deshalb
 * <praefix>/alter und <praefix>/zaehler als veroeffentlichte Themen. Gemessen
 * am 04.09.2026 an der gerenderten Seite: 48 Themen in der Tabelle, 46
 * gesendet - die Differenz genau diese beiden. Wer die Tabelle abarbeitete,
 * legte zwei virtuelle Eingaenge an, die nie einen Wert bekamen, und zwar
 * ausgerechnet die beiden, die sagen sollen, ob das Plugin noch lebt.
 *
 * Jetzt fragen Sender und Tabelle dieselbe Funktion.
 */
function ro_mqtt_ausgenommen($name)
{
    return in_array(strtoupper((string) $name), array('ALTER', 'ZAEHLER'), true);
}

function ro_mqtt_werte($st, $dev = 1)
{
    /* DAS GERAET MUSS IM ZUSTAND STEHEN.
     *
     * ro_feldwert() holt ANN, AUDIO, PUSH und PTEST ueber
     * ro_meldeflags($st['dev']). ro_zeile() setzt $st['dev'] (HTTP-Weg war
     * deshalb richtig), ro_state() setzt den Schluessel nie - und diese
     * Funktion reichte $dev bis 1.1.3 nicht weiter. Gemessen am 04.09.2026
     * mit gesetztem Merker ann_2: HTTP meldete ANN=1, MQTT meldete ann=0.
     * Wer zwei Roboter hat und ueber MQTT arbeitet, bekam fuer den zweiten
     * nie ein Meldefenster. */
    $st['dev'] = max(1, (int) $dev);
    $m = array();
    foreach (ro_felder() as $name => $f) {
        if (ro_mqtt_ausgenommen($name)) { continue; }
        $m[strtolower($name)] = ro_feldwert($name, $st);
    }
    // Vier Klartexte, die es ueber HTTP nicht gibt (dort waeren sie in der
    // Zeile ein Trennzeichenproblem).
    $m['status'] = $st['text'];
    $m['fehlertext'] = $st['fehlertext'];
    $m['ereignistext'] = $st['evtext'];
    $m['meldung'] = ro_meldung_lesen($dev);
    // Die Langform fuer bestehende Loxone-Vorlagen (ro_mqtt_langform()).
    foreach (ro_mqtt_langform() as $lang => $kurz) {
        if (array_key_exists($kurz, $m)) { $m[$lang] = $m[$kurz]; }
    }
    return $m;
}

/* ================= Gruppe 2 (1.1.22): MQTT-Weg fuer Werte und Befehle =====================
 *
 * Hausherr 18.10.2026 (Bauvorschrift Gruppe 1): Werte UND Befehle zwischen Plugin und Loxone gehen ueber MQTT;
 * Musterprojekt, Vorlagen und Haus nutzen nur MQTT, die HTTP-Wege bleiben fuer bestehende Anlagen. Gateway V1 und
 * V2 werden beide unterstuetzt. Hausherr 19.10.2026 (Nachtrag 2): fuer Gateway-Werte gibt es KEINE Importvorlage -
 * die LoxBerry-Anleitung zum Gateway verlangt einfache Virtuelle Eingaenge (Regeln/07 R2_078); der Reiter
 * "Einbindung in Loxone" zeigt dafuer die Namenstabelle. Entwurf: Musterprojekt/entwurf_gruppe2_sv.txt,
 * Abschnitte 2 und 3; Entscheidungen Musterprojekt/ENTSCHEIDUNGEN_GRUPPE2_MQTT.md.
 */

/**
 * Der Name, den das MQTT-Gateway aus einem Thema bildet (Regeln/07 Abschnitt 1; Gateway V2 build_vi_name, am Geraet
 * gelesen 18.10.2026): "/", "%" und Leerzeichen werden "_". EINE Funktion fuer Namenstabelle, Hakenliste,
 * Baustein-Listen und Selbstpruefung - ein Eingang, dessen Name nicht genau so heisst, bekommt nie einen Wert.
 * $thema ohne Praefix ('code', 'status/zaehler'); die Themen unter status/ haengen immer an der Wurzel
 * (ro_mqtt_lebenszeichen()), alle anderen am Praefix des Roboters (Roboter n: <praefix>/n).
 */
function ro_mqtt_gateway_name($dev, $thema, $praefix = null)
{
    $wurzel = ro_mqtt_thema_saeubern($praefix === null ? ro_config()['mqtt_topic'] : $praefix);
    $vor = strpos((string) $thema, 'status/') === 0 ? $wurzel : ro_mqtt_praefix($wurzel, $dev);
    return str_replace(array('/', '%', ' '), '_', $vor . '/' . $thema);
}

/**
 * Die Werte, die ueber das MQTT-Gateway nach Loxone gehen - EINE Liste fuer die Namenstabelle (Schritt 3), die
 * Hakenliste fuer Gateway V2 (Schritt 2) und die Selbstpruefung (Entwurf sv 2.5). Reihenfolge der Hakenliste des
 * Entwurfs: die Felder aus ro_felder() (ohne ALTER und ZAEHLER, ro_mqtt_ausgenommen()), beim ersten Roboter das
 * Lebenszeichen status/zaehler, status/ok und status/befehle (sendet die Befehlsbruecke), danach die vier Texte.
 * Nicht darin: status/ts (in Loxone kein Alter daraus rechnen, E13), die sechs Langformen (nur fuer Vorlagen vor
 * 1.1.10, E12), die Befehls- und Quittungsthemen.
 * "Noncached" (N, nur Gateway V2) brauchen die Werte, die jede Runde mit demselben Wert kommen und nach einem
 * Neustart des Miniservers sonst bis zur naechsten Aenderung auf 0 stuenden: ok, status/ok, status/befehle.
 * Rueckgabe Liste array('thema', 'name', 'bedeutung', 'bereich', 'text' (bool), 'digital' (bool), 'noncached').
 */
function ro_mqtt_namen($dev = 1, $praefix = null)
{
    $dev = max(1, min(RO_ROBOTER_MAX, (int) $dev));
    $wurzel = ro_mqtt_thema_saeubern($praefix === null ? ro_config()['mqtt_topic'] : $praefix);
    $aus = array();
    $dazu = function ($thema, $bedeutung, $bereich, $text, $digital, $nc) use (&$aus, $dev, $wurzel) {
        $vor = strpos($thema, 'status/') === 0 ? $wurzel : ro_mqtt_praefix($wurzel, $dev);
        $aus[] = array('thema' => $vor . '/' . $thema, 'name' => ro_mqtt_gateway_name($dev, $thema, $wurzel),
                       'bedeutung' => (string) $bedeutung, 'bereich' => (string) $bereich, 'text' => (bool) $text,
                       'digital' => (bool) $digital, 'noncached' => (bool) $nc);
    };
    foreach (ro_felder() as $name => $f) {
        if (ro_mqtt_ausgenommen($name)) { continue; }
        $bereich = empty($f[0]) ? '0/1' : $f[1] . ' … ' . $f[2] . ($f[3] !== '' ? ' ' . $f[3] : '');
        $dazu(strtolower($name), $f[4], $bereich, false, empty($f[0]), $name === 'OK');
    }
    /* Nachbau 27.10.: das Lebenszeichen steht beim ERSTEN eingerichteten Roboter (bis hierher fest bei 1 - eine
     * Anlage mit Roboter 2 bis 5 ohne Roboter 1 bekam die drei Haken nie). Ohne Roboter: 1. */
    $ro_erster = ro_mqtt_namen_geraete();
    if ($dev === (int) $ro_erster[0]) {
        $dazu('status/zaehler', ro_t('MQTT.T_ZAEHLER'), '0 … 999', false, false, false);
        $dazu('status/ok', ro_t('MQTT.T_OK'), '0/1', false, true, true);
        $dazu('status/befehle', ro_t('MQTT.T_BEFEHLE'), '-1 … 1', false, false, true);
    }
    foreach (array('status' => 'MQTT.T_STATUSTEXT', 'fehlertext' => 'MQTT.T_FEHLERTEXT',
                   'ereignistext' => 'MQTT.T_EREIGNISTEXT', 'meldung' => 'MQTT.T_MELDUNG') as $k => $s) {
        $dazu($k, ro_t($s), ro_t('LOX.ART_TEXT'), true, false, false);
    }
    return $aus;
}

/** Die Roboternummern fuer Namenstabelle und Hakenliste: die eingerichteten, sonst Roboter 1. */
function ro_mqtt_namen_geraete()
{
    $n = array_keys(ro_robots());
    sort($n);
    return $n ? $n : array(1);
}

/**
 * Nachtwelle N3 (1.1.25): die Hakenliste fuer Gateway V2 - alle Eintraege von ro_mqtt_namen() fuer jeden
 * eingerichteten Roboter (das Lebenszeichen beim ersten). EINE Funktion fuer die Tabelle im Reiter Einbindung
 * (Schritt 2) und den Selbsttest gegen subscriptions.json (Regeln/07: Vorlage und Pruefung aus einer Funktion).
 * Rueckgabe die Eintraege von ro_mqtt_namen() ('thema' voll mit Praefix, 'name', 'noncached', ...).
 */
function ro_mqtt_v2_soll()
{
    $aus = array();
    foreach (ro_mqtt_namen_geraete() as $d) {
        foreach (ro_mqtt_namen($d) as $z) { $aus[] = $z; }
    }
    return $aus;
}

/** Die angehakten Themen des MQTT-Gateways V2 (gesund.php): Thema => Noncached, null = nicht lesbar. */
function ro_mqtt_v2_abos($daten)
{
    return gesund_abos($daten);
}

/**
 * Nachtwelle N3 (1.1.25): Soll gegen Ist (Rein). Fehlt ein Thema der Hakenliste in den Abos, steht es in fehlt[];
 * braucht es "Noncached" (N) und hat es nicht, steht es in ohne_nc[].
 * Traegt ein Datenpunkt ohne Noncached-Bedarf "Noncached", steht er in nc_zuviel[] und ist ein Fehler
 * (Hausform wie MGiSmart 1.1.28 mg_v2_haken_abgleich(), Vereinheitlichung 29.10.2026).
 * Rueckgabe array(ok bool, fehlt[], ohne_nc[], angehakt, soll, davon Noncached, nc_zuviel[]).
 */
function ro_mqtt_v2_abgleich(array $soll, array $abo)
{
    $nc = 0;
    foreach ($soll as $i => $e) {
        $soll[$i]['name'] = $e['thema'];
        if (!empty($e['noncached'])) { $nc++; }
    }
    list($ok, $fehlt, $ohne, $zuviel, $da, $n) = gesund_haken_abgleich($soll, $abo);
    return array($ok === 1, $fehlt, $ohne, $da, $n, $nc, $zuviel);
}

/**
 * Nachtwelle N3 (1.1.25): die Zeile "MQTT-Gateway V2: Datenpunkte angehakt" der Selbstpruefung (Reiter Test).
 * Liest nur general.json (ro_mqtt_gateway_info()) und config/system/subscriptions.json. Rueckgabe array(1|0|2, Text):
 * 1 alle Datenpunkte der Hakenliste angehakt und "Noncached" bei den mit N markierten; 0 es fehlt etwas (die Themen
 * werden genannt); 2 trifft nicht zu (Gateway V1, MQTT aus) oder nicht feststellbar.
 */
function ro_mqtt_v2_haken_lage($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $g = ro_mqtt_gateway_info();
    if ($g === null || (int) $g['fassung'] === 0) { return array(2, ro_t('PRUEF.V2_UNKLAR')); }
    if ((int) $g['fassung'] < 2) { return array(2, ro_t('PRUEF.V2_V1')); }
    if (empty($cfg['mqtt_enabled'])) { return array(2, ro_t('PRUEF.MQTT_AUS')); }
    $roh = @file_get_contents(ro_paths()['lbhome'] . '/config/system/subscriptions.json');
    $abo = ($roh === false || trim($roh) === '') ? null : ro_mqtt_v2_abos(json_decode($roh, true));
    if ($abo === null) { return array(2, ro_t('PRUEF.V2_UNKLAR_DATEI')); }
    list($ok, $fehlt, $ohne, $da, $soll, $nc, $zuviel) = ro_mqtt_v2_abgleich(ro_mqtt_v2_soll(), $abo);
    if ($soll === 0) { return array(2, ro_t('PRUEF.V2_LEER')); }   // leere Hakenliste: kein Urteil
    if ($ok) { return array(1, sprintf(ro_t('PRUEF.V2_OK'), $soll, $nc)); }
    $kurz = function ($l) {
        if (!$l) { return '-'; }
        return implode(', ', array_slice($l, 0, 8)) . (count($l) > 8 ? ' … (+' . (count($l) - 8) . ')' : '');
    };
    return array(0, sprintf(ro_t('PRUEF.V2_FEHLT'), $da, $soll, $kurz($fehlt), $kurz($ohne))
        . ($zuviel ? '; ' . sprintf(ro_t('PRUEF.V2_NC_ZUVIEL'), $kurz($zuviel)) : ''));
}

/* ---------------- Befehlsbruecke (gemeinsames Modul, bin/befehlsbruecke.php) ---------------- */

/** Der bin-Ordner mit der Befehlsbruecke: installiert <wurzel>/bin/plugins/<ordner>, im ausgepackten Archiv (und in
 *  den Pruefstandskopien) bin/ neben webfrontend/. '' = nicht vorhanden. */
function ro_bin_dir()
{
    $p = ro_paths();
    if ($p['lbhome'] !== '') {
        $d = $p['lbhome'] . '/bin/plugins/' . $p['plugin'];
        if (is_file($d . '/befehlsbruecke.php')) { return $d; }
    }
    $d = dirname(dirname(__DIR__)) . '/bin';
    return is_file($d . '/befehlsbruecke.php') ? $d : '';
}

/** Die Befehlsbruecke als Bibliothek laden (BB_NUR_LADEN) und die Zuordnung der Linie holen und pruefen.
 *  Rueckgabe array(Tabelle oder null, Fehlertext). */
function ro_befehle_tabelle()
{
    $bin = ro_bin_dir();
    if ($bin === '') { return array(null, 'bin/befehlsbruecke.php fehlt'); }
    if (!function_exists('bb_zuordnung_laden')) {
        if (!defined('BB_NUR_LADEN')) { define('BB_NUR_LADEN', true); }
        require_once $bin . '/befehlsbruecke.php';
    }
    list($z, $fehler) = bb_zuordnung_laden($bin . '/befehle_zuordnung.php');
    if ($z === null) { return array(null, $fehler); }
    list($fehl) = bb_zuordnung_pruefen($z);
    if ($fehl) { return array(null, $fehl[0]); }
    return array($z, '');
}

/**
 * Die Befehlsbruecke nach dem Speichern im Reiter MQTT sofort starten bzw. anhalten (befehlsbruecke.sh start|stop).
 * Der Waechter im Minutentakt (bb_waechter() in bin/cron.php) startet hoechstens alle 600 s neu (Neustart-Bremse
 * der Stammfassung) - ohne den Direktstart liefe die Bruecke nach dem Einschalten bis zu zehn Minuten nicht (Bauart
 * fer_bruecke_schalten() aus FerienFeiertage 1.2.27). Gestartet wird nur mit beiden Voraussetzungen (Haken und MQTT,
 * dazu ein eingerichteter Roboter); angehalten nur, was laeuft.
 * Rueckgabe array(rc, Ausgabe, 'start'|'stop'|''); rc 0 = erledigt oder nichts zu tun.
 */
function ro_bruecke_schalten()
{
    list($z, $fehler) = ro_befehle_tabelle();
    if ($z === null) { return array(1, $fehler, ''); }
    $p = bb_pfade();
    if (!$p) { return array(1, 'keine LoxBerry-Installation erkannt', ''); }
    $e = bb_einstellungen($z);
    if (is_array($e) && $e['annehmen']) {
        list($rc, $aus) = bb_sh($p, 'start');
        return array($rc, $aus, 'start');
    }
    if (bb_dienste()) {
        list($rc, $aus) = bb_sh($p, 'stop');
        return array($rc, $aus, 'stop');
    }
    return array(0, '', '');
}

/** Die Befehlsliste aus bb_liste() - EINE Quelle fuer Reiter, Vorlage und Musterprojekt (Entwurf gemeinsam 2.6).
 *  Rueckgabe array(Liste oder null, Fehlertext). */
function ro_befehle_liste()
{
    list($z, $fehler) = ro_befehle_tabelle();
    if ($z === null) { return array(null, $fehler); }
    return array(bb_liste($z, bb_einstellungen($z)), '');
}

/**
 * Die Vorlage der MQTT-Befehle (eigener Ausgang "Saugroboter MQTT-Befehle" an den UDP-Eingang des Gateways,
 * bb_vorlage()). Entwurf sv E7: fuer die fuenf Textbefehle (segments, zone, goto, reset, ruhezeit) schreibt
 * bb_vorlage() nur einen Kommentar; die Linie ergaenzt sie mit dem Beispielwert aus ro_befehle() Spalte 0 - sonst
 * fehlten in der Vorlage fuenf der 17 Befehle. Rueckgabe array(name, inhalt) oder null.
 */
function ro_vorlage_befehle()
{
    list($l) = ro_befehle_liste();
    if ($l === null) { return null; }
    $port = ro_mqtt_udpport();
    $xml = bb_vorlage($l, ro_host(), $port > 0 ? $port : 11884);
    $bsp = ro_befehle();
    foreach ($l['befehle'] as $b) {
        if ($b['art'] !== 'text' || $b['muster'] || !isset($bsp[$b['name']]) || $bsp[$b['name']][0] === '') { continue; }
        $kom = '<!-- Text ' . bb_xml($b['name']) . ': selbst anlegen, Befehl bei Ein: publish ' . bb_xml($b['thema'])
             . ' <fester Text>, hoechstens ' . (int) $b['max_byte'] . ' Byte -->';
        $neu = bb_vorlage_befehl($b['titel'], 'text bis ' . (int) $b['max_byte'] . ' Byte, Beispielwert - im Befehl '
             . 'aendern' . ($b['eingreifend'] ? ', eingreifend' : '') . ', nie retain',
             'publish ' . $b['thema'] . ' ' . $bsp[$b['name']][0], '', false);
        $xml = str_replace("\t" . $kom, $neu, $xml);
    }
    /* 1.1.33: fuer jeden eingerichteten Roboter ab Nummer 2 die Befehle als echte Zeilen statt der 17 Kommentare
     * "Muster {nr}/...: je Wert selbst anlegen" (Hinweis eines Pruefers). Gebaut wie bb_vorlage() fuer Roboter 1,
     * mit eingesetzter Geraetenummer; ohne zweiten Roboter bleibt die Vorlage wie bisher. bb_vorlage() selbst ist
     * Stammcode der Befehlsbruecke und bleibt unveraendert. */
    $nrn = array();
    foreach (array_keys(ro_robots()) as $n) { if ((int) $n >= 2) { $nrn[] = (int) $n; } }
    if ($nrn) {
        $zeilen = array();
        foreach ($nrn as $n) {
            foreach ($l['befehle'] as $b) {
                if (!$b['muster']) { continue; }
                $titel = str_replace(' Roboter N ', ' Roboter ' . $n . ' ', $b['titel']);
                $ers = function ($s) use ($n) { return str_replace('{nr}', (string) $n, (string) $s); };
                $kom = $b['art'] . ($b['eingreifend'] ? ', eingreifend' : '') . ', nie retain';
                if ($b['art'] === 'auswahl') {
                    foreach ($b['loxone']['je_wert'] as $wert => $ein) {
                        $zeilen[] = bb_vorlage_befehl(preg_replace('/ \(MQTT\)\z/', ' ' . $wert . ' (MQTT)', $titel), $kom, $ers($ein), '', false);
                    }
                    continue;
                }
                if ($b['art'] === 'text') {
                    $roh = substr($b['name'], strlen('{nr}/'));
                    if (!isset($bsp[$roh]) || $bsp[$roh][0] === '') { continue; }
                    $zeilen[] = bb_vorlage_befehl($titel, 'text bis ' . (int) $b['max_byte'] . ' Byte, Beispielwert - im Befehl aendern'
                        . ($b['eingreifend'] ? ', eingreifend' : '') . ', nie retain', 'publish ' . $ers($b['thema']) . ' ' . $bsp[$roh][0], '', false);
                    continue;
                }
                if ($b['art'] === 'ganz' || $b['art'] === 'zahl') { $kom = $b['min'] . ' bis ' . $b['max'] . ', ' . $kom; }
                $zeilen[] = bb_vorlage_befehl($titel, $kom, $ers($b['loxone']['ein']), $ers($b['loxone']['aus']), $b['loxone']['analog']);
            }
        }
        $xml = preg_replace('/\t<!-- Muster [^\r\n]*-->\r\n/', '', $xml);
        $xml = str_replace('</VirtualOut>', implode("\r\n", $zeilen) . "\r\n" . '</VirtualOut>', $xml);
    }
    return array('VQ_saugroboter_mqtt.xml', $xml);
}

/** Zustand der Befehlsbruecke fuer die Reiter MQTT und Test (Entwurf gemeinsam 2.11).
 *  Rueckgabe array(1 = laeuft | 0 = sollte laufen und steht oder defekt | 2 = aus, Text). */
function ro_bruecke_zustand()
{
    list($z, $fehler) = ro_befehle_tabelle();
    if ($z === null) {
        return array(0, sprintf(ro_t(ro_bin_dir() === '' ? 'BEFEHL.Z_FEHLT' : 'BEFEHL.Z_DEFEKT'), $fehler));
    }
    list($soll, $grund) = bb_soll_ermitteln();
    if ($soll === 1) { return array(2, ro_t('BEFEHL.Z_AUS')); }
    if ($soll !== 0) { return array(0, sprintf(ro_t('BEFEHL.Z_DEFEKT'), $grund)); }
    $zu = bb_zustand_lesen();
    $alter = (is_array($zu) && isset($zu['ts'])) ? time() - (int) $zu['ts'] : -1;
    if (!bb_dienste() || $alter < 0 || $alter > BB_WACHE_GRENZE || empty($zu['abo'])) {
        $warum = (is_array($zu) && !empty($zu['fehler'])) ? ' (' . $zu['fehler'] . ')' : '';
        return array(0, sprintf(ro_t('BEFEHL.Z_STEHT'), $warum));
    }
    $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
    $letzter = '';
    if (isset($zu['letzter']) && is_array($zu['letzter']) && isset($zu['letzter']['name'])) {
        $letzter = sprintf(ro_t('BEFEHL.Z_LETZTER'), (string) $zu['letzter']['name'],
            (string) (isset($zu['letzter']['ergebnis']) ? $zu['letzter']['ergebnis'] : ''),
            max(0, time() - (int) (isset($zu['letzter']['zeit']) ? $zu['letzter']['zeit'] : time())));
    }
    return array(1, sprintf(ro_t('BEFEHL.Z_LAEUFT'), date('d.m.Y H:i', (int) (isset($zu['start']) ? $zu['start'] : 0)),
        (int) (isset($zl['angenommen']) ? $zl['angenommen'] : 0), (int) (isset($zl['abgelehnt']) ? $zl['abgelehnt'] : 0),
        $letzter));
}

/** Die Einrichtungspruefung der Befehlsbruecke (dasselbe wie "befehlsbruecke.php --pruefen", im selben Prozess
 *  ueber bb_pruefen()). Rueckgabe array(1 ohne [FEHL] | 0, Text). */
function ro_bruecke_pruefen()
{
    list($z, $fehler) = ro_befehle_tabelle();
    if (!function_exists('bb_pruefen')) { return array(0, $fehler); }
    ob_start();
    $rc = bb_pruefen();
    $aus = (string) ob_get_clean();
    $fehl = array();
    foreach (explode("\n", $aus) as $l) {
        if (strpos($l, '[FEHL]') === 0) { $fehl[] = trim(substr($l, 6)); }
    }
    if ($rc === 0 && !$fehl) {
        return array(1, $z !== null ? sprintf(ro_t('PRUEF.BRUECKE_OK'), count($z['befehle'])) : '');
    }
    return array(0, implode('; ', $fehl));
}

/** Der Parameter ?p= (HTTP) bzw. der Wert eines Textbefehls (MQTT) - eng gefasst, bevor er irgendwohin geht. Aus
 *  robo.php ro_param() hierher gezogen (Entwurf sv 3.2), Wirkung unveraendert: '' bleibt '', mehr als 64 Zeichen
 *  oder ein Zeichen ausserhalb [A-Za-z0-9,:_/-] ergibt false. */
function ro_param_pruefen($p)
{
    $p = is_string($p) ? $p : '';
    if ($p === '') { return ''; }
    if (strlen($p) > 64) { return false; }
    // Alles, was die Befehle brauchen: Ziffern, Buchstaben, Komma, Doppelpunkt,
    // Bindestrich, Unterstrich, Schraegstrich - und sonst nichts.
    return preg_match('#^[A-Za-z0-9,:_/\-]+$#', $p) ? $p : false;
}

/** Woher kommt der laufende Befehl ('http', 'mqtt' oder seit 1.1.31 'auto')? Nur fuer die Protokollzeile von ro_command(). */
function ro_befehl_quelle($setzen = null)
{
    static $quelle = 'http';
    if ($setzen !== null) { $quelle = in_array($setzen, array('mqtt', 'auto'), true) ? $setzen : 'http'; }     // 1.1.31: auto
    return $quelle;
}

/** 1.1.31: der Zusatz der Protokollzeile eines Befehls - "(MQTT)" ueber die Befehlsbruecke, "(Automatik)" aus ro_auto_lauf(). */
function ro_befehl_quelle_zusatz()
{
    $q = ro_befehl_quelle();
    return $q === 'mqtt' ? ' (MQTT)' : ($q === 'auto' ? ' (Automatik)' : '');
}

/**
 * Einen Steuerbefehl ausfuehren - der Befehlsteil des Endpunkts robo.php (bis 1.1.21 dort Z. 171-215), herausgezogen
 * OHNE die Wirkung des HTTP-Wegs zu aendern (Entwurf sv 3.3): dieselbe Reihenfolge der Pruefungen (Befehl gegen
 * ro_befehle(), Parameter, Gleichwert-Bremse, ro_command(), Merker vergessen), dieselben Antwortzeilen, HTTP-Codes
 * und Protokollzeilen. robo.php prueft vorher das Token und gibt Zeile und Code aus; die Befehlsbruecke ruft
 * dieselbe Funktion mit Quelle 'mqtt' (bin/befehle_zuordnung.php) - ins Protokoll kommt dann "(MQTT)".
 * Rueckgabe array('http' => Code, 'zeile' => Antwortzeile mit Zeilenende, 'ok' => 0|1).
 */
function ro_befehl_ausfuehren($cmd, $dev = 1, $p = '', $quelle = 'http')
{
    $raus = function ($http, $zeile) {
        return array('http' => (int) $http, 'zeile' => $zeile,
                     'ok' => ((int) $http === 200 && strpos($zeile, ';OK=1') !== false) ? 1 : 0);
    };
    $dev = max(1, (int) $dev);
    $cmd = is_string($cmd) ? strtolower(trim($cmd)) : '';
    if (!preg_match('/^[a-z]{1,20}$/', $cmd) || !isset(ro_befehle()[$cmd])) {
        return $raus(400, "CMD;OK=0;ERR=BEFEHL\n");
    }
    $p = ro_param_pruefen($p);
    if ($p === false) {
        return $raus(400, 'CMD;OK=0;BEFEHL=' . $cmd . ";ERR=PARAMETER\n");
    }
    /* C4 (X-7): Gleichwert-Unterdrueckung fuer Sollwerte, siehe ro_gleichwert_*(). Erst hier, hinter Token, Befehl
     * und Parameterpruefung: ein abgewiesener Aufruf merkt nichts. */
    $gw_wert = ro_gleichwert_wert($cmd, $p);
    $gw_schl = $dev . '|' . $cmd;
    $gw_marke = '';
    if ($gw_wert !== null) {
        list($gw_urteil, $gw_seit, $gw_marke) = ro_gleichwert_pruefen($gw_schl, $gw_wert);
        if ($gw_urteil === 'MERKER') {
            ro_log_if_changed('gleichwert', 'Endpunkt: der Merker der Gleichwert-Unterdrueckung ('
                . ro_gleichwert_datei() . ') laesst sich nicht oeffnen, sperren oder schreiben - '
                . 'Sollwert-Befehle werden mit 503 abgewiesen, bis das behoben ist.');
            return $raus(503, 'CMD;OK=0;BEFEHL=' . $cmd . ";GRUND=BREMSE_MERKER\n");
        }
        if ($gw_urteil === 'UNVERAENDERT') {
            return $raus(200, 'CMD;OK=1;BEFEHL=' . $cmd . ';UNVERAENDERT=1;SEIT_S=' . (int) $gw_seit . "\n");
        }
    }
    $vorher = ro_befehl_quelle();
    ro_befehl_quelle($quelle);
    try {
        list($ok, $info) = ro_command($cmd, $dev, $p);
    } finally {
        ro_befehl_quelle($vorher);
    }
    if ($gw_marke !== '' && (int) $ok !== 1) {
        // Nicht angekommen: nicht gemerkt, der naechste gleiche Befehl geht hinaus.
        ro_gleichwert_vergessen($gw_schl, $gw_marke);
    }
    /* $info kommt aus ro_command() und ist entweder "HTTP <n>" oder einer von wenigen festen Saetzen. Trotzdem wird
     * es gesaeubert: eine Antwortzeile, die ein Semikolon oder einen Zeilenumbruch aus einer fremden Quelle traegt,
     * zerfaellt fuer den Miniserver in zwei. */
    $info = preg_replace('/[^A-Za-z0-9 _\.\-]/', ' ', (string) $info);
    return $raus(200, 'CMD;OK=' . $ok . ';BEFEHL=' . $cmd . ';INFO=' . $info . "\n");
}

/**
 * Das Ergebnis von ro_befehl_ausfuehren() fuer die Quittung der Befehlsbruecke: array(bool ok, string grund).
 * "angenommen" bei OK=1 - auch UNVERAENDERT=1 der Gleichwert-Bremse (Entwurf sv 3.3, wie Marstek); sonst der Grund
 * aus der Antwortzeile (ERR, GRUND oder INFO, z. B. PARAMETER, BREMSE_MERKER, "HTTP 404", "Roboter nicht
 * konfiguriert").
 */
function ro_befehl_quittung(array $e)
{
    if (!empty($e['ok'])) { return array(true, ''); }
    $z = trim((string) (isset($e['zeile']) ? $e['zeile'] : ''));
    foreach (array('ERR', 'GRUND', 'INFO') as $k) {
        if (preg_match('/;' . $k . '=([^;]+)/', $z, $m)) { return array(false, trim($m[1])); }
    }
    return array(false, 'Roboter antwortet nicht');
}

/** Gruppe 2 (1.1.22): Schluessel, die eine Sicherung aus einer Fassung vor 1.1.22 noch nicht kennt - sie duerfen in
 *  der Datei fehlen und gelten dann mit ihrer Vorgabe (aus). Bauart awm_spaet_schluessel() (Abfuhrkalender 1.4.25). */
function ro_spaet_schluessel()
{
    /* 1.1.31: auto (fehlt -> Vorgabe: fuer keinen Roboter an). 1.1.33: ansage_regeln - bis 1.1.32 trug keine Sicherung
     * den Schluessel (er stand nicht in ro_vorgaben()); fehlt er, gelten die Regeln ab Werk, wie bisher nach dem Zurueckspielen. */
    return array('befehle_mqtt_ein', 'befehle_mqtt_steuern', 'auto', 'ansage_regeln', 'schaubild');
}

/* ---------------- Sprachausgabe ----------------
 *
 * Nr. 36 b, Stufe 2 (1.1.15): gesprochen, geprueft und gezeichnet wird ueber die gemeinsame
 * Sprachausgabe (sprachausgabe.php, Abschrift 1.1.1): ansage_sprechen() fuer alle Ausgabearten
 * (Loxone Music Server, MusicServer4Home, eigene Vorlage, Alexa-NG, Google-Lautsprecher ueber
 * Chromecast 4 Lox NG), ansage_formular_html()/_lesen() im Reiter Einstellungen,
 * ansage_testansage() hinter dem Knopf im Reiter Test, ansage_pruefzeile() fuer die Zeile dort.
 * Bis 1.1.14 (Stufe 1) fuehrte die Linie eigene Zweige (ro_sprech_rufen/_bewerten/_sprechen,
 * ro_pruef_sprech, ro_tts_url, eigener Ruf an den Music Server, eigene Wertpruefung); sie sind
 * entfallen.
 *
 * Ab Werk unveraendert: Ausgabeart Music Server ohne IP; gesprochen wird nur mit dem Haken
 * "Audioausgabe aktiv" (notify.audio, ab Werk aus); dieselben sechs Ausgabearten wie bisher
 * (ohne 'aus' - der Haken ist der Schalter). Gruppe 28 (1.1.23, E5): dazu Sonos4Lox und SonoX
 * (Modul 1.1.4; SonoX schickt Ansagetexte an Google - Hinweis im Modulblock). Neu und gewollt: Adresse und
 * Vorlage muessen im Heimnetz liegen (Speichern, Zurueckspielen und vor jedem Senden); ins
 * Protokoll nur die Kurzform ansage_kurz() - nie Text, Token oder die Adresse des Music Servers.
 */

/** Die Ausgabewege der Sprachausgabe - EINE Liste fuer Formular, Pruefung und Ansage (wie bis 1.1.14). Weitere
 *  Ausgabeziele (Tabelle, 'ziele') seit 1.1.25 mit Stamm 1.2.1 - ro_mit_zielen() unten; ohne Tabelle wie bisher. */
function ro_tts_wege()
{
    // Gruppe 28 (1.1.23, E5; Pflegewelle 22): dazu Sonos4Lox und SonoX (Modul 1.1.4).
    return array('musicserver', 'ms4h', 'audioserver', 'custom', 'alexang', 'cc4lox', 'sonos4lox', 'sonox');
}

/** Welle Mehrfach-Ziele (Sprachmodul 1.2.1): bietet diese Linie die Tabelle der weiteren Ausgabeziele an? Nur, wenn die
 *  geladene Abschrift sie kann - laden zwei Abschriften im selben Prozess, gilt die zuerst geladene. */
function ro_mit_zielen() {
    return version_compare(ANSAGE_FASSUNG, '1.2.0', '>=') && function_exists('ansage_ziele_html')
        && function_exists('ansage_ziele_pruefen') && function_exists('ansage_testknoepfe_html');
}

/** Welle Mehrfach-Ziele (1.1.25), X-2: die sechs Felder der Tabelle (name[N]) fuer rb_eingabe_felder() - nur, wenn die
 *  geladene Abschrift die Tabelle kann. */
function ro_ziele_x2_felder()
{
    return ro_mit_zielen() ? array('tts_ziel_art', 'tts_ziel_wo', 'tts_ziel_laut', 'tts_ziel_sprache', 'tts_ziel_ein',
                                   'tts_ziel_loeschen') : array();
}

/** Welle Mehrfach-Ziele (1.1.25), X-2: aus den Eingaben der Einmalmeldung (name => array(N => Wert)) wieder das POST der
 *  Tabelle (ziele_post); null, wenn die Tabelle nicht darin steht (die gespeicherten Ziele bleiben sichtbar). */
function ro_ziele_x2_post(array $werte)
{
    $p = array();
    foreach (array('tts_ziel_art', 'tts_ziel_wo', 'tts_ziel_laut', 'tts_ziel_sprache', 'tts_ziel_ein', 'tts_ziel_loeschen') as $n) {
        if (!isset($werte[$n]) || !is_array($werte[$n])) { continue; }
        foreach ($werte[$n] as $i => $v) {
            if (is_string($v) && preg_match('/^[2-9]\z/', (string) $i)) { $p[$n][(int) $i] = $v; }
        }
    }
    return isset($p['tts_ziel_art']) ? $p : null;
}

/**
 * Kontext der gemeinsamen Sprachausgabe: Webport, Kopfzeile, Ordner fuer ansage_regeln.json und
 * <art>_letzte.json (der Datenordner), Texte aus [ANSAGE].
 * Den Satz zur Kennung TTS_EINTRAG bringt das Modul seit 1.1.2 selbst mit; die eigene Umlenkung
 * (GRUND.TTS_EINTRAG) ist seit 1.1.17 gestrichen. 'werk': die Werksart dieser Linie ist der Music
 * Server (ro_config()) - ohne den Eintrag sagte die Seite "Ab Werk aus". ART_HINWEIS bleibt
 * linieneigen (EINST.TTS_ART_HINWEIS, wie Ferien): gesprochen wird erst mit dem Haken
 * "Audioausgabe aktiv" (notify.audio, ab Werk aus), den der Modulsatz nicht nennt. Die Zeilen
 * fuer den Reiter Test maskiert die Oberflaeche selbst ('e' gibt den Text unveraendert zurueck).
 */
function ro_ansage_k()
{
    $d = ro_paths()['datadir'];
    return array(
        'port'   => ro_webport(),
        'kopf'   => array('User-Agent: LoxBerry Saugroboter'),
        'ordner' => @is_dir($d) ? $d : ro_tmpdir(),
        't'      => function ($s) { return ro_t($s); },
        'werk'   => 'musicserver',
        'schluessel' => array('ART_HINWEIS' => 'EINST.TTS_ART_HINWEIS'),
    );
}

/* ---------------- Sprachansagen: Regeln aus dem Stamm (1.1.27, Welle S2, Stamm sprachausgabe.php 1.3.2) ----------------
 *
 * Nachtruhe, Sperre und Schalter "Ansagen aus" stehen im Stamm. Ab Werk EIN: ansage_werk_block() in den Vorgaben, also nur fuer einen
 * nie gespeicherten Block; ein gespeicherter bleibt, auch 'aus'. Ein Minutenlauf und ein Dienst sprechen nie selbst: Sie legen den Anlass
 * in <Daten>/ansage_warte.json, ein abgekoppelter Sender (php -r, eigene Sperre) spricht und wartet auf die Lautsprecher.
 */

/** So alt darf ein wartender Anlass werden (nach einem Update oder Hang wird nichts Aufgestautes angesagt). */
if (!defined('RO_ANSAGE_HOECHSTALTER')) { define('RO_ANSAGE_HOECHSTALTER', 600); }

/** Die Regeln: gespeichert und gueltig, sonst aus einer alten Einstellung dieser Linie, sonst die Vorgabe (mit Nachtruhe). */
function ro_ansage_regeln($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $g = '';
    if (isset($cfg['ansage_regeln'])) {
        $r = ansage_regeln_wert($cfg['ansage_regeln'], $g);
        return $r === null ? ansage_regeln_vorgaben() : $r;
    }
    $r = ansage_regeln_vorgaben();
    $p = ansage_regeln_wert($r, $g);
    return $p === null ? ansage_regeln_vorgaben() : $p;
}

/** Die Warteliste unter einer Dateisperre aendern: $fn(Liste) -> array(neue Liste, Ergebnis). */
function ro_ansage_warte($fn)
{
    $d = ro_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $h = meld_auf($d . '/ansage_warte.json');
    if ($h === null) { return null; }
    $alt = json_decode((string) stream_get_contents($h), true);
    list($neu, $erg) = call_user_func($fn, is_array($alt) ? $alt : array());
    meld_fuellen($h, $neu);
    fclose($h);
    return $erg;
}

/**
 * Anlaesse hinlegen und den Sender starten; wartet auf nichts. $l: Eintraege fuer ansage_regel_sprechen() (schluessel, text, dringend,
 * sperre_min, nur_nach). Die Schale schliesst vor dem exec jede Deskriptor-Nummer ueber 2, sonst erbte der Sender die Sperren des Rufers.
 */
function ro_ansage_legen(array $l, $jetzt = null)
{
    if (!$l) { return 'nichts'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    ro_ansage_warte(function ($alt) use ($l, $jetzt) {
        foreach ($l as $e) { $alt[] = $e + array('zeit' => $jetzt); }
        return array(array_slice($alt, -50), null);
    });
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY) && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg('chdir(dirname($argv[1])); $_SERVER["SCRIPT_FILENAME"] = $_SERVER["PHP_SELF"] = $argv[1]; require $argv[1]; ro_ansage_senden();') . ' -- ' . escapeshellarg(__FILE__);
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Das Sprechtoken aus Alexa-NG und Chromecast4lox uebernehmen (Stamm 1.3.1). Schreibt NUR bei einer Aenderung, nennt nie das Token. */
function ro_ansage_token_pflegen($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    list($neu, $her2, $g) = ansage_token_abgleich(ro_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), ro_ansage_k());
    if (!$g) { return false; }
    $cfg = ro_config();
    $cfg['tts'] = $neu;
    $cfg['ansage_token_herkunft'] = $her2;
    if (!ro_config_speichern($cfg)) { return false; }
    ro_log('Ansage: Sprechtoken uebernommen (' . implode(', ', $g) . ').');
    return true;
}

/** Der Block fuer Testansage und Pruefzeile: uebernommene Token aufgeloest. Nur im Speicher. */
function ro_ansage_vor_ort($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    return ansage_tafel_einreihen(ansage_token_fuer_lauf(ro_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), ro_ansage_k()), ro_ansage_regeln($cfg), ro_ansage_k(), true);     // Stamm 1.4.0: die Tafel, wenn sie bereitsteht
}

/** Der Block fuer die Pruefzeile: nur die eingerichteten Ziele; ist keines eingerichtet, sagt die Zeile "aus" statt eines Kreuzes. */
function ro_ansage_pruefblock($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $t = ro_tts($cfg);
    if ($t['mode'] === 'aus') { return $t; }
    list($b) = ansage_ziele_bereit(ro_ansage_vor_ort($cfg), ro_ansage_k());
    if ($b === null) { $t['mode'] = 'aus'; return $t; }
    return $b;
}

/** Die Lage im Reiter Test: Ziele, Nachtruhe, Schalter. Nur im geoeffneten Reiter (der Schalter fragt den Broker). */
function ro_ansage_lage_html($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $k = ro_ansage_k();
    $o = array();
    foreach (ansage_regel_lage(ro_tts($cfg), ro_ansage_regeln($cfg), $k, true) as $z) {
        $o[] = '<div class="sm-hilfe">' . htmlspecialchars((string) $z[1], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    return implode("\n", $o) . "\n";
}

/** Die Felder der Regeln fuer die Einmalmeldung (X-2). */
function ro_ansage_regel_felder(array $anlaesse = array())
{
    return ansage_regeln_x2_felder($anlaesse);
}

/**
 * Im Vorgang sprechen, wo der Rufer das Ergebnis braucht (Antwort an Loxone, Befehl): Regeln aus dem Stamm mit "dringend, ohne Sperre" - es zaehlt nur der Schalter.
 * Schalter gesetzt: stand -1, Kennung SCHALTER. Nichts bereit oder Original-Audioserver: wie bisher ansage_sprechen(), damit die Antwort sagt, was fehlt.
 */
function ro_ansage_direkt($text, array $e = array(), $tts = null)
{
    $conf = ro_config();
    $k = ro_ansage_k();
    $t = $tts === null ? ro_tts($conf) : $tts;
    $a = ansage_regel_sprechen(array($e + array('schluessel' => 'direkt', 'text' => (string) $text, 'dringend' => true, 'sperre_min' => 0)), $t, ro_ansage_regeln($conf), $k);
    if ($a['r'] !== null) { return $a['r']; }
    if ($a['regel'] === 'SCHALTER') {
        return array('stand' => -1, 'kennung' => 'SCHALTER', 'art' => isset($t['mode']) ? (string) $t['mode'] : '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    }
    return ansage_sprechen((string) $text, $t, $k);
}

/**
 * Der Sender: eigene Sperre, nimmt die Warteliste und spricht nach den Regeln. "aus" und "kein Ziel eingerichtet" hinterlassen keine Zeile;
 * ein gescheitertes Ziel genau eine je Aenderung (ab Werk EIN darf kein Protokoll vollaufen). Text und Token stehen nie im Protokoll.
 */
function ro_ansage_senden($jetzt = null, $noch = 20)
{
    $d = ro_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $fh = @fopen(meld_ort($d . '/ansage_senden.lock'), 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $erg = 'nichts';
    $l = ro_ansage_warte(function ($alt) { return array(array(), $alt); });
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $frisch = array();
    foreach (is_array($l) ? $l : array() as $e) {
        if (is_array($e) && isset($e['zeit']) && $jetzt - (int) $e['zeit'] <= RO_ANSAGE_HOECHSTALTER) { $frisch[] = $e; }
    }
    $frisch = meld_ueberholt($frisch);
    if ($frisch) {
        $conf = ro_config();
        ro_ansage_token_pflegen($conf);
        $conf = ro_config();
        ro_meld_senden($frisch, $conf);     // 1.1.46: dieselben Anlaesse an SignalBot (eigene Haken)
        $frisch = ro_meld_nur_ansage($frisch, $conf);     // die Ansage nur mit ihrem eigenen Haken
        $a = ansage_regel_sprechen($frisch, ro_tts($conf), ro_ansage_regeln($conf), ro_ansage_k());
        $erg = $a['regel'] !== '' ? $a['regel'] : 'gesprochen';
        if ($a['r'] !== null) {
            $merk = $d . '/ansage_lage.txt';
            $lage = $a['r']['stand'] === 1 ? 'gesprochen' : ansage_kurz($a['r']);
            if ($a['r']['stand'] === 1 || (string) @file_get_contents($merk) !== $lage) { ro_log('Ansage: ' . ansage_regel_kurz($a)); }
            @file_put_contents($merk, $lage);
        } elseif (!in_array($a['regel'], array('AUS', 'KEIN_ZIEL', 'KEIN_TEXT'), true)) {     // KEIN_TEXT: alles war nur fuer SignalBot
            ro_log('Ansage entfaellt: ' . ansage_regel_kurz($a));
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    // was waehrend des Sendens dazukam, traf auf die Sperre
    if ($noch > 0 && ro_ansage_warte(function ($alt) { return array($alt, count($alt)); })) { ro_ansage_senden($jetzt, $noch - 1); }
    return $erg;
}

/** Der Block tts der geltenden Konfiguration (vervollstaendigt; ein nie gesetzter: ab Werk EIN). */
function ro_tts($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    list($t) = ansage_unbekannte_verwerfen(is_array($cfg['tts']) ? $cfg['tts'] : array());
    return ansage_block_oder_aus($t + array('mode' => 'musicserver'), array_merge(array('aus'), ro_tts_wege()));
}

/**
 * Die Zeile "Sprachausgabe" im Reiter Test: array(Stand 1/0/2, Text). Alexa-NG und Chromecast 4 Lox
 * NG werden nur bei geoeffnetem Reiter Test gefragt (selftest=1, spricht nicht); der Music Server
 * nie (eine Probe spraeche). Ist "Audioausgabe aktiv" aus, ist die Zeile ein Strich.
 */
function ro_pruef_ansage(array $cfg, $offen)
{
    $k = ro_ansage_k();
    $k['e'] = function ($s) { return (string) $s; };     // die Oberflaeche maskiert die Zeile selbst
    list($st, $text) = ansage_pruefzeile(ro_ansage_pruefblock($cfg), (bool) $offen, $k);
    if (empty($cfg['notify']['audio'])) {
        return array(2, ro_t('PRUEF.ANSAGE_AUS') . ' ' . $text);
    }
    return array($st === 1 ? 1 : ($st === 0 ? 0 : 2), $text);
}

/** Meldefenster fuer Loxone: 1 fuer 10 Minuten nach einem meldewuerdigen Ereignis. */
function ro_ann_active($dev = 1) {
    $f = ro_tmpdir() . '/ann_' . (int) $dev;
    return (is_file($f) && time() - filemtime($f) < 600) ? 1 : 0;
}
function ro_ptest_active() {
    $f = ro_tmpdir() . '/ptest';
    return (is_file($f) && time() - filemtime($f) < 300) ? 1 : 0;
}
/** Der Text zur letzten Meldung. Bis 1.0.14 wurde er geschrieben und NIRGENDS
 *  gelesen - ANN=1 sagte "es gibt eine Meldung", ohne dass jemand an sie
 *  herankam. Jetzt steht er in der Oberflaeche und unter <praefix>/meldung. */
function ro_meldung_lesen($dev = 1) {
    $f = ro_tmpdir() . '/anntext_' . (int) $dev;
    if (!is_file($f) || time() - filemtime($f) > 86400) { return ''; }
    return trim((string) @file_get_contents($f));
}

/**
 * Die vier Meldeflags an EINER Stelle: ann, audio, push, ptest.
 *
 * Sie standen bis 1.0.12 nur in der HTTP-Antwort. Wer auf MQTT umstellte,
 * verlor sie ersatzlos: kein Meldefenster, keine Freigaben und vor allem
 * kein PTEST, also keine Moeglichkeit mehr, den Push-Weg zu pruefen, ohne
 * auf ein echtes Ereignis zu warten.
 */
function ro_meldeflags($dev = 1)
{
    $cfg = ro_config();
    return array(
        'ann'   => ro_ann_active($dev),
        'audio' => empty($cfg['notify']['audio']) ? 0 : 1,
        'push'  => empty($cfg['notify']['push']) ? 0 : 1,
        'ptest' => ro_ptest_active(),
    );
}

/**
 * Was je Roboter schon gemeldet ist: fehler (zuletzt gemessen: Stoerung), ereignisse (Kennungen der offenen), material (Tag),
 * seit (Beginn je Anlass oder Kennung), still (Anlaesse und Kennungen, die noch auf keinem Weg hinausgingen). Mit dem Haken eines
 * Anlasses faellt sein Merker.
 * Im Datenordner, damit es Neustart und Update uebersteht. Ohne die Datei gelten die Merker der Vorfassung aus dem Zwischenordner.
 */
function ro_gemeldet_datei($n) { return ro_datadir() . '/gemeldet_' . (int) $n . '.json'; }

function ro_gemeldet_lesen($n)
{
    $d = json_decode(meld_merker_lesen(ro_gemeldet_datei($n)), true);
    if (!is_array($d)) {
        $v = ro_tmpdir() . '/evm_' . (int) $n . '_';
        $ev = json_decode((string) @file_get_contents(ro_tmpdir() . '/ev_' . (int) $n . '.json'), true);
        $d = array('fehler' => is_array($ev) && isset($ev['code']) && (int) $ev['code'] === 9 ? 1 : 0, 'ereignisse' => array(),
                   'material' => is_file(ro_tmpdir() . '/mat_' . (int) $n . '_' . date('Ymd')) ? date('Ymd') : '');
        foreach (glob($v . '*') ?: array() as $g) { $d['ereignisse'][] = substr($g, strlen($v)); }
    }
    return array('fehler' => empty($d['fehler']) ? 0 : 1,
                 'ereignisse' => array_values(array_filter(isset($d['ereignisse']) ? (array) $d['ereignisse'] : array(), 'is_string')),
                 'material' => isset($d['material']) && is_string($d['material']) ? $d['material'] : '',
                 'seit' => array_filter(isset($d['seit']) ? (array) $d['seit'] : array(), 'is_int'),
                 'still' => array_values(array_filter(isset($d['still']) ? (array) $d['still'] : array(), 'is_string')));
}

/** Schreibt nur bei einer Aenderung; danach sind die Merker der Vorfassung weg. */
function ro_gemeldet_schreiben($n, array $neu, array $alt)
{
    $f = ro_gemeldet_datei($n);
    if ($neu === $alt && is_file($f)) { return; }
    if (meld_merker_schreiben($f, (string) json_encode($neu)) !== 'daten') {
        ro_log_if_changed('gemeldet_' . (int) $n, 'Merker der Meldungen nicht geschrieben: Rechte und Platz im Datenordner pruefen.');
        return;
    }
    foreach (array_merge(glob(ro_tmpdir() . '/evm_' . (int) $n . '_*') ?: array(), glob(ro_tmpdir() . '/mat_' . (int) $n . '_*') ?: array()) as $g) { @unlink($g); }
}

function ro_ereignis_kennung(array $ev) { return substr(md5((string) $ev['id'] . '|' . $ev['typ']), 0, 12); }

/** Cron: Ereignisse erkennen (fertig, Fehler, Material, Valetudo-Ereignis) und melden. */
function ro_events_check($zustaende = null) {
    $cfg = ro_config();
    foreach (ro_robots() as $n => $r) {
        $st = is_array($zustaende) && isset($zustaende[$n]) ? $zustaende[$n] : ro_state($n);
        $f = ro_tmpdir() . '/ev_' . $n . '.json';
        /* C2 (Durchgang 01.10.2026): antwortet der Roboter nicht, wird nichts
         * gemeldet und ev_N.json NICHT ueberschrieben - der letzte GEMESSENE
         * Code bleibt, wie ro_state() es mit last_N.json haelt. */
        if (!isset($st['ok']) || (int) $st['ok'] !== 1) { continue; }
        $prev = is_file($f) ? (json_decode((string) @file_get_contents($f), true) ?: array()) : array();
        $gem_alt = ro_gemeldet_lesen($n);
        $gem = $gem_alt;
        foreach ($gem['seit'] as $x => $t) { $gem['seit'][$x] = min($t, time()); }     // Uhr zurueckgestellt
        /* Gesammelt, nicht ueberschrieben. Bis 1.0.14 schrieben Fertig,
         * Fehler und Material nacheinander DIESELBE Variable; fiel die
         * Wartungswarnung in derselben Minute an, in der eine Reinigung
         * endete, verschwand "ist fertig" ersatzlos.
         * Gruppe 28 (1.1.23, S15): die Saetze kommen aus der Sprachdatei ([MELDUNG], de/en, mit Umlauten) - sie sind
         * zugleich Ansagetext; die Sprache der Ansage ist die der Oberflaeche (ro_sprache()). */
        $meldungen = array();
        /* $s: Anlass oder Kennung, $stand wie bei meld_nachholen(), $seit: Beginn. Merkt sich, was besteht und auf keinem Weg gemeldet
         * wurde; wahr, wenn es jetzt nachzuholen ist. */
        $offen = function ($a, $s, $schluessel, $stand, $seit) use (&$gem, $gem_alt, $cfg) {
            $will = ro_meld_will($a, $cfg);
            $war = in_array($s, $gem_alt['still'], true);
            $gem['still'] = array_values(array_diff($gem['still'], array($s)));
            if ($stand > 0 && !$will && ($war || empty($cfg['notify']['audio']) || !ansage_gesprochen($schluessel, $seit, ro_tts($cfg), ro_ansage_k()))) { $gem['still'][] = $s; }
            return $stand === 1 && $will && $war;
        };
        /* Rueckgabe: womit der Eintrag jetzt noch einmal zu legen ist, null = gar nicht. */
        $nachtrag = function ($a, $stand, $seit) use (&$gem, $offen, $n) {
            $jetzt = $offen($a, $a, $a . '|' . $n, $stand, $seit);
            $weg = ro_meld_nachholen($a . '|' . $n, in_array($a, $gem['still'], true) ? 0 : ($jetzt ? 2 : $stand), time());
            return $jetzt ? array() : ($weg !== '' ? array('weg' => $weg) : null);
        };
        // Reinigung beendet
        if (!empty($cfg['notify']['fertig']) && ro_reinigung_lief($prev) && ro_reinigung_beendet($st['code'])) {
            /* Gruppe 2 (1.1.22, -1-Regel): ohne Reinigungsbilanz vom Geraet (-1, beim T12 immer) nur "ist fertig." */
            $meldungen['fertig'] = ($st['flaeche'] < 0 || $st['dauer'] < 0)
                ? sprintf(ro_t('MELDUNG.FERTIG'), $st['name'])
                : sprintf(ro_t('MELDUNG.FERTIG_BILANZ'), $st['name'],
                          ro_sprache() === 'de' ? str_replace('.', ',', (string) $st['flaeche']) : (string) $st['flaeche'],
                          (int) $st['dauer']);
        }
        // Fehler
        $gem['fehler'] = (int) $st['code'] === 9 && !empty($cfg['notify']['fehler']) ? 1 : 0;
        $ro_legen = array();
        $stoertext = $st['fehlertext'] !== ''
            ? sprintf(ro_t('MELDUNG.FEHLER_MIT'), $st['name'], $st['fehlertext'])
            : sprintf(ro_t('MELDUNG.FEHLER'), $st['name']);
        $lage = !$gem['fehler'] ? 0 : ($gem_alt['fehler'] ? 1 : 2);
        if ($lage === 2) { $meldungen['fehler'] = $stoertext; $gem['seit']['fehler'] = time(); }
        $nach = $nachtrag('fehler', $lage, isset($gem['seit']['fehler']) ? $gem['seit']['fehler'] : 0);
        if ($nach !== null) { $ro_legen[] = array('schluessel' => 'fehler|' . $n, 'text' => $stoertext) + $nach; }
        // Valetudo-Ereignis (hoechstens einmal je Ereignis); der Merker faellt erst, wenn eine gelesene Liste es nicht mehr fuehrt.
        if (!empty($st['evlesbar']) && isset($st['evoffen']) && is_array($st['evoffen'])) {
            $gem['ereignisse'] = array_values(array_intersect($gem['ereignisse'], array_map('ro_ereignis_kennung', $st['evoffen'])));
        }
        if (empty($cfg['notify']['ereignis'])) { $gem['ereignisse'] = array(); }
        $gem['still'] = array_values(array_intersect($gem['still'], array_merge(array('fehler', 'material'), $gem['ereignisse'])));
        $gem['seit'] = array_intersect_key($gem['seit'], array_flip(array_merge(array('fehler'), $gem['ereignisse'])));
        /* 1.1.30 (SR-3): je offenes Ereignis. Bis 1.1.29 zaehlte nur das letzte der Liste, die anderen kamen erst, wenn es
         * quittiert war. Ein Zustand der Vorfassung (Zwischenspeicher) kennt evoffen nicht. */
        // 1.1.38: -1 heisst "mehr offene Ereignisse als der Feldbereich" (ro_feld_messwert()); gemeldet wird trotzdem.
        $ev_lage = array();     // je Ereignisart: 2 neu, 1 gemeldet und noch offen, 0 auf keinem Weg gemeldet
        $ev_saetze = array();
        if (!empty($cfg['notify']['ereignis']) && ($st['event'] > 0 || ((int) $st['event'] === -1 && !empty($st['evoffen'])))) {
            $ev_offen = isset($st['evoffen']) && is_array($st['evoffen']) ? $st['evoffen']
                      : array(array('id' => (string) $st['evid'], 'typ' => (int) $st['evtyp']));
            foreach ($ev_offen as $ev) {
                $t = (int) $ev['typ'];
                if ($t <= 0) { continue; }
                $k = ro_ereignis_kennung($ev);
                $da = in_array($k, $gem['ereignisse'], true);
                if (!$da) { $gem['seit'][$k] = time(); }
                $seit = isset($gem['seit'][$k]) ? $gem['seit'][$k] : 0;     // 0: noch die Vorfassung hat es gemeldet, ihr Schluessel nennt keine Art
                $nach = $offen('ereignis', $k, 'ereignis|' . $n . ($seit > 0 ? '|' . $t : ''), $da ? 1 : 2, $seit);
                $satz = sprintf(ro_t('MELDUNG.EREIGNIS'), $st['name'], ro_event_text($t));
                if ($da) {
                    if ($nach && (!isset($ev_lage[$t]) || $ev_lage[$t] !== 2)) { $ro_legen[] = array('schluessel' => 'ereignis|' . $n . '|' . $t, 'text' => $satz); $ev_lage[$t] = 2; }
                    $ev_lage += array($t => in_array($k, $gem['still'], true) ? 0 : 1);
                    continue;
                }
                $gem['ereignisse'][] = $k;
                $ev_lage[$t] = 2;
                $ev_saetze[$t] = $satz;
            }
            if ($ev_saetze) { $meldungen['ereignis'] = implode(' ', $ev_saetze); }
        }
        for ($t = 1; $t <= 8 && !empty($st['evlesbar']); $t++) {
            $weg = ro_meld_nachholen('ereignis|' . $n . '|' . $t, isset($ev_lage[$t]) ? $ev_lage[$t] : 0, time());
            if ($weg !== '') { $ro_legen[] = array('schluessel' => 'ereignis|' . $n . '|' . $t, 'text' => sprintf(ro_t('MELDUNG.EREIGNIS'), $st['name'], ro_event_text($t)), 'weg' => $weg); }
        }
        // Verbrauchsmaterial (hoechstens einmal taeglich)
        if (empty($cfg['notify']['material'])) { $gem['material'] = ''; }
        elseif ($st['material_warn']) {
            $nach = $nachtrag('material', $gem['material'] !== date('Ymd') ? 2 : 1, strtotime(date('Y-m-d')));
            $teile = $nach !== null || $gem['material'] !== date('Ymd') ? ro_material_faellig($st, $cfg) : array();
            $satz = $teile ? sprintf(ro_t('MELDUNG.WARTUNG'), $st['name'], implode(', ', $teile)) : '';
            if ($teile && $gem['material'] !== date('Ymd')) { $meldungen['material'] = $satz; }
            elseif ($teile) { $ro_legen[] = array('schluessel' => 'material|' . $n, 'text' => $satz) + $nach; }
            $gem['material'] = date('Ymd');
        }
        ro_gemeldet_schreiben($n, $gem, $gem_alt);
        /* Nachbau 27.10.: ohne neuen Anlass eine Fehlermeldung, die nicht mehr gilt, abloesen (ro_meldung_abloesen()). */
        if (!$meldungen) { ro_meldung_abloesen($n, $st); }
        if ($meldungen) {
            $text = implode(' ', $meldungen);
            @touch(ro_tmpdir() . '/ann_' . $n);
            @file_put_contents(ro_tmpdir() . '/anntext_' . $n, $text);
            ro_write_json(ro_tmpdir() . '/annteile_' . $n . '.json', array('teile' => $meldungen, 'ts' => time()));
            /* Saugroboter-k1 (1.1.15, Entscheidung Nr. 18): der Satz ist zugleich der Ansagetext
             * (Gruss davor) - ins Protokoll kommen nur die Anlaesse und seine Laenge. */
            ro_log('Meldung: ' . implode(', ', array_keys($meldungen)) . ' (' . ansage_zeichen($text) . ' Zeichen)');
            /* Je Anlass ein Eintrag, bei Ereignissen je Art: sonst fiele ein Ereignis anderer Art in die Sperre des vorigen. */
            foreach ($meldungen as $ro_ma => $ro_mt) {
                foreach ($ro_ma === 'ereignis' ? $ev_saetze : array($ro_mt) as $t => $satz) {
                    $k = $ro_ma . '|' . $n . ($ro_ma === 'ereignis' ? '|' . $t : '');
                    if (!in_array($k, array_column($ro_legen, 'schluessel'), true)) { $ro_legen[] = array('schluessel' => $k, 'text' => $satz); }
                }
            }
        }
        if ($ro_legen && (!empty($cfg['notify']['audio']) || ro_meld_aktiv($cfg))) {     // 1.1.46: auch fuer die Meldung an SignalBot
            $ro_legen[0]['text'] = ro_t('MELDUNG.GRUSS') . ' ' . $ro_legen[0]['text'];
            ro_ansage_token_pflegen($cfg);
            ro_ansage_legen($ro_legen);
        }
        ro_write_json($f, array('code' => $st['code'], 'ts' => time(), 'lief' => ro_lief_danach(ro_reinigung_lief($prev), $st['code'])));
    }
}

/** Welche Verbrauchsteile sind unter der Warnschwelle? Klartext fuer die Meldung. */
function ro_material_faellig($st, $cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $warn_h = max(0, (int) $cfg['warn_hours']);
    $warn_p = max(0, (int) $cfg['warn_prozent']);
    $prozent = ro_verbrauch_prozentfelder();
    // Gruppe 28 (1.1.23, S15): die Namen aus der Sprachdatei ([MELDUNG] TEIL_<FELD>, mit Umlauten).
    $teile = array();
    foreach (ro_meldung_teile() as $k) {
        if (!isset($st[$k])) { continue; }
        $grenze = in_array($k, $prozent, true) ? $warn_p : $warn_h;
        if ($st[$k] >= 0 && $st[$k] <= $grenze) { $teile[] = ro_t('MELDUNG.TEIL_' . strtoupper($k)); }
    }
    return $teile;
}

/* ==================================================================
 * Sprache (Pflicht: Deutsch und Englisch)
 *
 * Englisch ist die Rueckfallebene, nicht Deutsch: wer eine dritte Sprache
 * eingestellt hat, versteht eher Englisch. Deshalb muss language_en.ini
 * immer vollstaendig sein.
 * ================================================================== */

function ro_sprache()
{
    $sprache = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $sprache = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $sprache = getenv('LBLANG');
    }
    $sprache = strtolower(substr((string) $sprache, 0, 2));
    return in_array($sprache, array('de', 'en'), true) ? $sprache : 'en';
}

/**
 * Text zu einem Schluessel "ABSCHNITT.SCHLUESSEL".
 *
 * Ist der Schluessel unbekannt, wird er selbst zurueckgegeben - so faellt
 * beim Durchsehen sofort auf, was noch fehlt, statt dass die Seite leer
 * bleibt.
 */
function ro_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        // Installiert liegen die Dateien unter
        // <Wurzel>/templates/plugins/<ordner>/lang/ - Wurzel und Ordner
        // kommen aus ro_paths(), EINER Stelle fuer die Wurzelregel.
        //
        // Bis 1.1.9 stand hier eine eigene Suche mit dem fest verdrahteten
        // Heimatverzeichnis des Benutzers loxberry als Rueckfall, und ohne
        // Wurzel wurde der Pfad ab der Laufwerkswurzel gebildet - VOR den
        // eigenen Sprachdateien. Was dort lag, lieferte die Texte (in WSL
        // gemessen, Pruefung-Saugroboter-Valetudo-1.1.10, Faelle C1 und C4).
        $wo = ro_paths();
        $pfad = '';
        if ($wo['lbhome'] !== '') {
            $pfad = $wo['lbhome'] . '/templates/plugins/' . $wo['plugin'] . '/lang';
        }
        if ($pfad === '' || !is_dir($pfad)) {
            // Nicht installiert (Entwicklung): neben dem Plugin nachsehen.
            $pfad = dirname(dirname(dirname(__FILE__))) . '/templates/lang';
        }
        $texte = @parse_ini_file($pfad . '/language_' . ro_sprache() . '.ini',
                                 true, INI_SCANNER_RAW);
        if (!is_array($texte)) { $texte = array(); }
        $rueck = @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW);
        if (is_array($rueck)) { $texte = array_replace_recursive($rueck, $texte); }
        // parse_ini_file mit INI_SCANNER_RAW liefert die Werte samt der
        // Anfuehrungszeichen zurueck, in die sie in der Datei stehen muessen.
        // Die gehoeren nicht in die Ausgabe.
        foreach ($texte as $ab => $paare) {
            if (!is_array($paare)) { continue; }
            foreach ($paare as $s => $w) {
                $texte[$ab][$s] = trim((string) $w, '"');
            }
        }
    }
    list($a, $s) = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$a][$s]) ? $texte[$a][$s] : $schluessel;
}

/* ---------------- Loxone-Vorlage (Hausstandard "Alles auf einmal anlegen") ---------------- */

/**
 * Die Befehlserkennung fuer Loxone - an EINER Stelle.
 *
 * Das fuehrende Semikolon ist Pflicht (REGELN_3, A11): Loxone nimmt die ERSTE
 * Fundstelle, und ohne Trennzeichen trifft ein Feldname auch dort, wo er
 * Endstueck eines laengeren ist.
 *
 * Bis 1.0.14 war das folgenlos - keines der 19 Feldnamenpaare kollidierte,
 * an der echten Antwortzeile nachgemessen. Mit den Feldern dieser Fassung
 * waere es das NICHT mehr:
 *
 *     FILTER=     traefe zuerst in     DOCKFILTER=
 *     BEHAELTER=  traefe zuerst in     DOCKBEHAELTER=
 *
 * Genau der Fall aus A11 (KM traf zuerst INSPKM). Deshalb steht das Muster
 * ab jetzt an einer Stelle, und die Sprachdateien tragen keine ausgeschriebenen
 * Suchtexte mehr.
 */
function ro_check($feld) { return '\i;' . $feld . '=\i\v'; }

/**
 * Die Feldtabelle - EINE Quelle fuer Antwortzeile, MQTT, Vorlage und Anleitung.
 *
 *   name => array(analog, min, max, einheit, beschreibung, retain, kachelname)
 *
 * [5] RETAIN - die Positivliste des Senders (ro_mqtt_retain_liste()): NUR der
 *     Wert 1 heisst zurueckbehalten, alles andere und ein fehlender Eintrag
 *     fluechtig. Hausstandard seit 03.09.2026: Zustaende retained, Messwerte
 *     mit Zeitbezug nicht. Nicht retained sind deshalb BATT (ein alter
 *     Ladestand saehe nach einem Ausfall aus wie ein frischer) sowie ANN und
 *     PTEST (das sind Zeitfenster von 10 bzw. 5 Minuten; retained stuende das
 *     Fenster fuer immer offen). Seit 1.1.10 auch OK nicht: "Roboter
 *     erreichbar" ist das Ergebnis der EIGENEN Abfrage, eine Aussage des
 *     Plugins ueber sich (Regeln/07, Entscheidung vom 19.09.2026). ALTER und
 *     ZAEHLER gehen ueber MQTT ohnehin nicht hinaus.
 *
 * [6] KACHELNAME - der Comment der Importvorlage wird in Loxone Config zum
 *     ANZEIGENAMEN des Bausteins, nicht zur Dokumentation. Bis 1.1.3 wanderte
 *     dort die ganze Erklaerspalte hinein; ROBO_CODE hiess danach
 *     "Statuszahl: 0 Ladestation, 1 bereit, 2 reinigt, ...". Die Erklaerung
 *     bleibt in [4] und steht in der Feldtabelle der Oberflaeche.
 */
function ro_felder() {
    /* U12 (Durchgang 01.10.2026): die Beschreibung [4] kommt aus der
     * Sprachdatei ([FELD]); der deutsche Text hier bleibt nur als Rueckfall.
     * Der Kachelname [6] ist der Name des Bausteins in der Vorlage und bleibt. */
    static $f = null;
    if ($f !== null) { return $f; }
    $f = array(
        'OK'       => array(0, 0, 1,     '',      '1 = Roboter erreichbar', 0, 'Erreichbar'),
        'CODE'     => array(1, 0, 9,     '',      'Statuszahl: 0 Ladestation, 1 bereit, 2 reinigt, 3 pausiert, 4 fährt zur Station, 5 fährt, 8 unbekannt, 9 Fehler', 1, 'Status'),
        'BATT'     => array(1, -1, 100,  '%',     'Batterie in Prozent (-1 = meldet das Gerät nicht)', 0, 'Batterie'),
        'LAEDT'    => array(0, 0, 1,     '',      '1 = lädt gerade', 1, 'Lädt'),
        // 1.1.38: Untergrenze -1 ("nicht plausibel", ro_feld_messwert()) bei FEHLER und EVENT, wie bei den uebrigen Messwerten.
        'FEHLER'   => array(1, -1, 100000, '',    'Herstellerfehlercode (0 = kein Fehler, -1 = nicht plausibel)', 1, 'Fehlercode'),
        'FSTUFE'   => array(1, -1, 4,    '',      'Schwere: -1 unbekannt, 0 keine, 1 Hinweis, 2 Warnung, 3 Fehler, 4 schwer', 1, 'Fehlerschwere'),
        'FTEIL'    => array(1, -1, 7,    '',      'Betroffenes Teil: -1 unbekannt, 0 keins, 1 Kern, 2 Strom, 3 Sensoren, 4 Motoren, 5 Navigation, 6 Anbauteile, 7 Station', 1, 'Fehler: Teil'),
        // Gruppe 2 (1.1.22, E3): die Reinigungsbilanz meldet -1, wenn das Geraet sie nicht liefert.
        'FLAECHE'  => array(1, -1, 1000, 'm2',    'letzte Reinigung: Fläche (-1 = meldet das Gerät nicht)', 1, 'Reinigung Fläche'),
        'DAUER'    => array(1, -1, 600,  'min',   'letzte Reinigung: Dauer (-1 = meldet das Gerät nicht)', 1, 'Reinigung Dauer'),
        'FLAECHEG' => array(1, -1, 10000000, 'm2', 'Gesamtwerte: Fläche (-1 = meldet das Gerät nicht)', 1, 'Gesamt Fläche'),
        'DAUERG'   => array(1, -1, 100000, 'h',   'Gesamtwerte: Stunden (-1 = meldet das Gerät nicht)', 1, 'Gesamt Stunden'),
        'ANZAHLG'  => array(1, -1, 100000, '',    'Gesamtwerte: Anzahl Reinigungen (-1 = meldet das Gerät nicht)', 1, 'Gesamt Reinigungen'),
        'FILTER'   => array(1, -1, 10000, 'h',    'Filter: Reststunden bis zum Wechsel (-1 = nicht verfügbar)', 1, 'Filter Rest'),
        'FILTER2'  => array(1, -1, 10000, 'h',    'Zweitfilter: Reststunden (-1 = nicht verfügbar)', 1, 'Zweitfilter Rest'),
        'BHAUPT'   => array(1, -1, 10000, 'h',    'Hauptbürste: Reststunden (-1 = nicht verfügbar)', 1, 'Hauptbürste Rest'),
        'BSEITE'   => array(1, -1, 10000, 'h',    'Seitenbürste: Reststunden (-1 = nicht verfügbar)', 1, 'Seitenbürste Rest'),
        'BSEITE2'  => array(1, -1, 10000, 'h',    'zweite Seitenbürste: Reststunden (-1 = nicht verfügbar)', 1, 'Seitenbürste 2 Rest'),
        'SENSOR'   => array(1, -1, 10000, 'h',    'Sensoren: Reststunden bis zum Reinigen (-1 = nicht verfügbar)', 1, 'Sensoren Rest'),
        'RAEDER'   => array(1, -1, 10000, 'h',    'Räder: Reststunden (-1 = nicht verfügbar)', 1, 'Räder Rest'),
        'MOP'      => array(1, -1, 10000, 'h',    'Wischbezug: Reststunden (-1 = nicht verfügbar)', 1, 'Wischbezug Rest'),
        'DOCKFILTER'    => array(1, -1, 100, '%', 'Filter der Station: Restanteil (-1 = keine Station)', 1, 'Station Filter'),
        'DOCKBUERSTE'   => array(1, -1, 100, '%', 'Bürste der Station: Restanteil (-1 = keine Station)', 1, 'Station Bürste'),
        'DOCKBEHAELTER' => array(1, -1, 100, '%', 'Staubbeutel der Station: Restanteil (-1 = keine Station)', 1, 'Station Staubbeutel'),
        'REINIGER' => array(1, -1, 100,  '%',    'Reinigungsmittel: Restanteil (-1 = nicht verfügbar)', 1, 'Reinigungsmittel'),
        'MATWARN'  => array(0, 0, 1,     '',      '1 = mindestens ein Teil unter der Warnschwelle', 1, 'Materialwarnung'),
        'BEHAELTER'  => array(1, -1, 1,  '',      'Staubbehälter eingesetzt (-1 = meldet das Gerät nicht)', 1, 'Staubbehälter'),
        'WASSERTANK' => array(1, -1, 1,  '',      'Wassertank eingesetzt (-1 = meldet das Gerät nicht)', 1, 'Wassertank'),
        'WISCHER'    => array(1, -1, 1,  '',      'Wischmodul angebaut (-1 = meldet das Gerät nicht)', 1, 'Wischmodul'),
        'DOCK'     => array(1, -1, 9,    '',      'Station: -1 keine, 0 bereit, 1 Pause, 2 saugt ab, 3 reinigt, 4 trocknet, 9 Fehler', 1, 'Station Zustand'),
        'SAUGST'   => array(1, -1, 7,    '',      'Saugstufe: -1 unbekannt, 0 aus, 1 min, 2 niedrig, 3 mittel, 4 hoch, 5 max, 6 turbo, 7 eigen', 1, 'Saugstufe'),
        'WASSER'   => array(1, -1, 7,    '',      'Wischwasser: -1 unbekannt, 0 aus, 1 min, 2 niedrig, 3 mittel, 4 hoch, 5 max, 6 turbo, 7 eigen', 1, 'Wischwasser'),
        'MODUS'    => array(1, -1, 4,    '',      'Betriebsart: -1 unbekannt, 1 saugen, 2 wischen, 3 saugen und wischen, 4 erst saugen, dann wischen', 1, 'Betriebsart'),
        'EVENT'    => array(1, -1, 99,   '',      'Anzahl offener Valetudo-Ereignisse (-1 = mehr als 99)', 1, 'Ereignisse offen'),
        'EVTYP'    => array(1, 0, 8,     '',      'Jüngstes Ereignis: 0 keins, 1 Staubbehälter voll, 2 Verbrauchsteil leer, 3 Wischmodul prüfen, 4 Störung, 5 Karte geändert, 6 Valetudo aktualisiert, 7 Valetudo-Fehler, 8 unbekannt', 1, 'Ereignisart'),
        'EVMUELL'  => array(0, 0, 1,     '',      '1 = Staubbehälter voll (Valetudo meldet es)', 1, 'Behälter voll'),
        'ANN'      => array(0, 0, 1,     '',      'Meldefenster aktiv', 0, 'Meldefenster'),
        'AUDIO'    => array(0, 0, 1,     '',      'Ansage freigegeben', 1, 'Ansage frei'),
        'PUSH'     => array(0, 0, 1,     '',      'Push freigegeben', 1, 'Push frei'),
        'PTEST'    => array(0, 0, 1,     '',      'Test-Push auslösen', 0, 'Test-Push'),
        'ALTER'    => array(1, -1, 100000, 's',   'Alter des letzten Cron-Laufs in Sekunden (-1 = noch keiner). Gehört auf eine Überwachung: ein festgefrorenes Ergebnis sieht sonst aus wie ein frisches.', 0, 'Alter letzter Lauf'),
        'ZAEHLER'  => array(1, 0, 999,   '',      'Laufzähler, läuft 0...999 um - steht er still, läuft der Cron nicht mehr', 0, 'Laufzähler'),
    );
    foreach ($f as $name => $z) {
        $t = ro_t('FELD.' . $name);
        if ($t !== 'FELD.' . $name) { $f[$name][4] = $t; }
    }
    return $f;
}

/** Der Wert eines Feldes aus dem Zustand - EINE Stelle fuer HTTP, MQTT und Vorlage. */
function ro_feldwert($name, $st)
{
    $flags = ro_meldeflags(isset($st['dev']) ? $st['dev'] : 1);
    $lauf = ro_lauf_lesen();
    switch ($name) {
        case 'OK': return (int) $st['ok'];
        case 'CODE': return (int) $st['code'];
        case 'BATT': return (int) $st['batterie'];
        case 'LAEDT': return (int) $st['laedt'];
        case 'FEHLER': return (int) $st['fehler'];
        case 'FSTUFE': return (int) $st['fstufe'];
        case 'FTEIL': return (int) $st['fteil'];
        case 'FLAECHE': return number_format((float) $st['flaeche'], 1, '.', '');
        case 'DAUER': return (int) $st['dauer'];
        case 'FLAECHEG': return number_format((float) $st['flaeche_gesamt'], 1, '.', '');
        case 'DAUERG': return number_format((float) $st['dauer_gesamt'], 1, '.', '');
        case 'ANZAHLG': return (int) $st['anzahl_gesamt'];
        case 'FILTER': return (int) $st['filter'];
        case 'FILTER2': return (int) $st['filter2'];
        case 'BHAUPT': return (int) $st['buerste_haupt'];
        case 'BSEITE': return (int) $st['buerste_seite'];
        case 'BSEITE2': return (int) $st['buerste_seite2'];
        case 'SENSOR': return (int) $st['sensor'];
        case 'RAEDER': return (int) $st['raeder'];
        case 'MOP': return (int) $st['mop'];
        case 'DOCKFILTER': return (int) $st['dock_filter'];
        case 'DOCKBUERSTE': return (int) $st['dock_buerste'];
        case 'DOCKBEHAELTER': return (int) $st['dock_behaelter'];
        case 'REINIGER': return (int) $st['reiniger'];
        case 'MATWARN': return (int) $st['material_warn'];
        case 'BEHAELTER': return (int) $st['behaelter'];
        case 'WASSERTANK': return (int) $st['wassertank'];
        case 'WISCHER': return (int) $st['wischer'];
        case 'DOCK': return (int) $st['dock'];
        case 'SAUGST': return (int) $st['saugstufe'];
        case 'WASSER': return (int) $st['wasserstufe'];
        case 'MODUS': return (int) $st['modus'];
        case 'EVENT': return (int) $st['event'];
        case 'EVTYP': return (int) $st['evtyp'];
        case 'EVMUELL': return (int) $st['evmuell'];
        case 'ANN': return (int) $flags['ann'];
        case 'AUDIO': return (int) $flags['audio'];
        case 'PUSH': return (int) $flags['push'];
        case 'PTEST': return (int) $flags['ptest'];
        case 'ALTER': return ro_lauf_alter();
        case 'ZAEHLER': return (int) $lauf['zaehler'];
    }
    return 0;
}

/** Die Antwortzeile fuer den Miniserver - EINE Stelle. */
function ro_zeile($st, $dev = 1)
{
    $st['dev'] = $dev;
    $teile = array('ROBO');
    foreach (ro_felder() as $name => $f) {
        $teile[] = $name . '=' . ro_feldwert($name, $st);
    }
    return implode(';', $teile);
}

/** Gepruefter PHP-Nachbau des LoxoneTemplateBuilder - Attributreihenfolge,
 *  CRLF und der Tabulator vor den Kindelementen entsprechen dem Original.
 *  Uebernommen aus LoxBerry-Plugin-APC-UPS, nur das Kuerzel getauscht. */
function ro_xml_virtual_in_http($kopf, $cmds) {
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualInHttp HintText="" ';
    $o .= 'Title="' . ro_x($kopf['title']) . '" ';
    $o .= 'Comment="' . ro_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . ro_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'PollingTime="' . ro_x(isset($kopf['polling']) ? $kopf['polling'] : '30') . '"';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf; // wie Original-Export aus Loxone Config 17.1
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . ro_x($c['title']) . '" ';
        $o .= 'Comment="' . ro_x($c['comment']) . '" ';
        $o .= 'Check="' . ro_x($c['check']) . '" ';
        $o .= 'Signed="' . ($c['min'] < 0 ? 'true' : 'false') . '" ';
        $o .= 'Analog="' . ($c['analog'] ? 'true' : 'false') . '" ';
        $o .= 'SourceValLow="0" ';
        $o .= 'DestValLow="0" ';
        $o .= 'SourceValHigh="1" ';
        $o .= 'DestValHigh="1" ';
        $o .= 'DefVal="0" ';
        $o .= 'MinVal="' . (int) $c['min'] . '" ';
        $o .= 'MaxVal="' . (int) $c['max'] . '" ';
        $o .= 'Unit="' . ro_x(isset($c['unit']) ? $c['unit'] : '<v>') . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

function ro_x($s) {
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** Der Rechnername fuer die angezeigten und erzeugten Adressen - EINE Stelle. */
function ro_host() {
    return isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST'])
        : (gethostname() ?: 'loxberry');
}

/** Die Adresse des Endpunkts - EINE Stelle fuer Vorlage, Tabelle und Knoepfe. */
function ro_endpunkt_pfad($werte = array())
{
    $p = '/plugins/' . ro_plugin_ordner() . '/robo.php';
    $teile = array();
    foreach ($werte as $k => $v) {
        $teile[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
    }
    return $p . ($teile ? '?' . implode('&', $teile) : '');
}

/**
 * Vorlage fuer den Import in Loxone Config. Rueckgabe: array(name, inhalt)
 *
 * $nur_belegte laesst die Felder weg, die dieser Roboter gerade nicht liefert
 * (-1). Die Feldliste ist mit 1.1.0 von 19 auf 41 gewachsen; wer einen
 * einfachen Sauger ohne Station und ohne Wischmodul hat, braucht die Haelfte
 * davon nicht. Die Vorgabe ist AUS - ein Feld, das gerade nur voruebergehend
 * fehlt, soll nicht stillschweigend verschwinden.
 */
function ro_vorlage($dev = 1, $nur_belegte = false) {
    $dev = max(1, min(RO_ROBOTER_MAX, (int) $dev));
    $st = $nur_belegte ? ro_state($dev) : null;
    $cmds = array();
    foreach (ro_felder() as $name => $f) {
        list($analog, $min, $max, $einheit, $text) = $f;
        /* Derselbe Vorsatz wie in der Ausgangsvorlage. Ohne ihn heisst der
         * Baustein in der Anlage schlicht "Status" - und so heisst dort
         * bereits ein TextState (gemessen 06.09.2026). */
        $kachel = 'Saugroboter' . ($dev > 1 ? ' ' . $dev : '') . ': '
                . (isset($f[6]) && $f[6] !== '' ? $f[6] : $name);
        if ($st !== null && $min < 0 && (int) ro_feldwert($name, $st) === -1) { continue; }
        $cmds[] = array(
            'title' => 'ROBO_' . $name . ($dev > 1 ? '_' . $dev : ''),
            /* Der Comment wird in Loxone Config zum ANZEIGENAMEN. Deshalb der
             * kurze Kachelname aus der Feldtabelle, nicht die Erklaerspalte. */
            'comment' => $kachel . ($einheit !== '' ? ' [' . $einheit . ']' : ''),
            'check' => ro_check($name),
            'unit' => ($einheit !== '' ? '<v.1> ' . $einheit : '<v.1>'),
            'analog' => $analog, 'min' => $min, 'max' => $max,
        );
    }
    return array('VI_saugroboter' . ($dev > 1 ? '_' . $dev : '') . '.xml', ro_xml_virtual_in_http(array(
        'title' => 'Saugroboter' . ($dev > 1 ? ' ' . $dev : ''),
        'address' => 'http://' . ro_host() . ro_endpunkt_pfad($dev > 1 ? array('dev' => $dev) : array()),
        'polling' => '30',
        'comment' => 'Erzeugt vom LoxBerry-Plugin Saugroboter (' . date('d.m.Y') . '). '
                   . 'Loxone Config legt beim Import neu an und überschreibt nichts - '
                   . 'zweimal eingelesen ergibt doppelte Bausteine.',
    ), $cmds));
}

/**
 * Zustand UND Fassung des LoxBerry-MQTT-Gateways.
 *
 * Die Fassung steht als Mqtt.Gatewayversion in general.json (ab Werk 1). Sie
 * entscheidet, was der Anwender eintragen muss:
 *   V1  Das Abo wird von Hand eingetragen - ohne den Eintrag kommt am
 *       Miniserver nichts an. Das ist die haeufigste Fehlerursache ueberhaupt.
 *   V2  Das Gateway erkennt die Themengruppe selbst; in den Subscriptions
 *       werden nur noch die gewuenschten Datenpunkte angehakt.
 *
 * Bis 1.0.14 sagte dieses Plugin zum Abo GAR NICHTS - weder das eine noch das
 * andere. Wer unter V1 einrichtete, wartete auf Werte, die nie kamen.
 *
 * Rueckgabe: null, wenn general.json nicht lesbar ist - sonst ein Feld mit
 * autostart (bool) und fassung (int, 0 = unbekannt). Die 0 wird NICHT auf 1
 * vorbelegt: "unbekannt" und "Fassung 1" sind verschiedene Aussagen.
 */
function ro_mqtt_gateway_info() {
    $p = ro_paths();
    if ($p['lbhome'] === '') { return null; }
    $d = @json_decode((string) @file_get_contents($p['lbhome'] . '/config/system/general.json'), true);
    if (!is_array($d) || !isset($d['Mqtt']) || !is_array($d['Mqtt'])) { return null; }
    return array(
        'autostart' => gesund_autostart(isset($d['Mqtt']['Gatewayautostart']) ? $d['Mqtt']['Gatewayautostart'] : null),
        'fassung'   => isset($d['Mqtt']['Gatewayversion']) ? (int) $d['Mqtt']['Gatewayversion'] : 0,
    );
}
/** Hausstandard: nur der Autostart, fuer die Warnung im Reiter MQTT. */
function ro_mqtt_gateway_autostart() {
    $m = ro_mqtt_gateway_info();
    return $m === null ? null : $m['autostart'];
}
/** Der Abo-Hinweis in der Fassung, die zum Gateway passt - aus EINER Quelle. */
function ro_abo_text() {
    $g = ro_mqtt_gateway_info();
    $f = ($g === null) ? 0 : (int) $g['fassung'];
    if ($f <= 0) { return ro_t('MQTT.ABO_UNBEKANNT'); }
    return ro_t($f >= 2 ? 'MQTT.ABO_V2' : 'MQTT.ABO_V1')
         . ' <span class="sm-mono">' . sprintf(ro_t('MQTT.ABO_GEMESSEN'), $f) . '</span>';
}

/** Vorlage der Steuerbefehle (Virtueller Ausgang) - Format wie Original-Export aus Loxone Config 17.1. */
function ro_vo_vorlage($dev = 1) {
    $cfg = ro_config();
    $tok = isset($cfg['aktionstoken']) ? (string) $cfg['aktionstoken'] : '';
    $dev = max(1, min(RO_ROBOTER_MAX, (int) $dev));
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualOut HintText="" Title="Saugroboter steuern' . ($dev > 1 ? ' ' . $dev : '')
        . ' (LoxBerry-Plugin)" Comment="Steuerbefehle über das Plugin '
        . ro_x(ro_plugin_ordner()) . ' - enthält das Aktionstoken." Address="http://'
        . ro_x(ro_host()) . '" CmdInit="" CloseAfterSend="true" CmdSep="">' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;
    /* Aus ro_befehle() erzeugt, nicht von Hand aufgezaehlt. Bis 1.0.14 standen
     * hier fuenf feste Zeilen, waehrend der Endpunkt acht Befehle kannte -
     * segments, fan und goto fehlten in der Vorlage vollstaendig. */
    /* Der Comment wird in Loxone Config zum ANZEIGENAMEN, nicht zur
     * Dokumentation. Deshalb steht hier der kurze dritte Eintrag aus
     * ro_befehle() und nicht die Erklaerspalte: die trug bis 1.1.4 bis zu
     * 98 Zeichen, und genau die standen danach als Bausteinname da.
     * Der Vorsatz macht den Namen in der Bausteinsuche eindeutig - dort
     * fehlt der Geraeteknoten (Regeln/07). */
    $vorsatz = 'Saugroboter' . ($dev > 1 ? ' ' . $dev : '') . ': ';
    foreach (ro_befehle() as $name => $b) {
        list($beispiel, $zweck) = $b;
        $anzeige = $vorsatz . (isset($b[2]) && $b[2] !== '' ? $b[2] : $zweck);
        $werte = array('cmd' => $name);
        if ($beispiel !== '') { $werte['p'] = $beispiel; }
        $werte['token'] = $tok;
        if ($dev > 1) { $werte['dev'] = $dev; }
        $o .= "\t" . '<VirtualOutCmd Title="' . ro_x(ucfirst($name) . ($dev > 1 ? ' ' . $dev : ''))
            . '" Comment="' . ro_x($anzeige) . '" CmdOnMethod="GET" CmdOffMethod="GET" ';
        $o .= 'CmdOn="' . ro_x(ro_endpunkt_pfad($werte)) . '" ';
        $o .= 'CmdOnHTTP="" CmdOnPost="" CmdOff="" CmdOffHTTP="" CmdOffPost="" CmdAnswer="" ';
        $o .= 'Analog="false" Repeat="0" RepeatRate="0" HintText=""/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return array('VQ_saugroboter' . ($dev > 1 ? '_' . $dev : '') . '_steuern.xml', $o);
}


/**
 * Den ganzen Konfigurationsstand ablegen - und sagen, ob es geklappt hat.
 *
 * Drei Dinge gehoeren dazu, und zwei davon fehlten bis 1.0.14:
 *   1. schreiben
 *   2. die Sicherungskopie NACHZIEHEN. Alle vier Speicherwege der Oberflaeche
 *      taten das; ausgerechnet das Zurueckspielen nicht. Gemessen stand danach
 *      in <ordner>.backup.json weiter das ALTE Aktionstoken - und genau diese
 *      Datei spielen postinstall, postupgrade und ro_config() zurueck, sobald
 *      robo.json leer oder {} ist.
 *   3. den Zwischenspeicher leeren. Sonst zeigt die Oberflaeche nach einer
 *      geaenderten Roboteradresse bis zu cache_sec Sekunden den Zustand des
 *      alten Geraets, mit dessen Namen.
 */
function ro_config_speichern($cfg, $lade_behalten = true, $leeren = true)
{
    $p = ro_paths();
    /* 1.1.46 (Lade-Beanstandungen, Regeln/05, Entscheidung des Hausherrn "Dateiwert behalten"): ein beim Laden
     * beanstandetes Feld, das der neue Stand nicht geaendert hat, behaelt seinen gespeicherten Wert - jeder Speicherweg
     * liest ro_config(), aendert einen Teil und schreibt hier ganz zurueck. Nicht beim Zurueckspielen und nicht beim
     * Knopf "Angezeigte Werte uebernehmen" ($lade_behalten = false). */
    if ($lade_behalten && is_array($cfg)) { $cfg = ro_lade_behalten($cfg); }
    /* ZWEI WACHEN, NICHT EINE.
     *
     * Bis 1.1.3 stand hier nur ro_wert_taugt() - die Formwache. Der Kopf von
     * ro_wert_pruefen() versprach dagegen "gegen dieselbe Positivliste, die
     * auch das Formular benutzt - eine zweite Wahrheit ueber zulaessige Werte
     * gibt es nicht", und genau diese Funktion wurde hier nie gerufen.
     * Gemessen am 04.09.2026: cache_sec="abc" und warn_hours=99999 wurden
     * geschrieben, Rueckgabe true - und wanderten in die Zweitschrift, wo sie
     * jedes Upgrade ueberlebten. Dieselbe Datei haette ro_sicherung_lesen()
     * abgelehnt.
     *
     * Fail closed: bei einem Durchfall wird GAR NICHTS geschrieben, und der
     * Grund steht im Protokoll - sonst sucht der Betreiber ihn in Loxone. */
    /* 1.1.46 (Lade-Beanstandungen, Entscheidung des Hausherrn 24.11.2026 Punkt 4): ein beim Laden beanstandeter Wert,
     * der unveraendert so bleibt, wie er in der Datei steht ("Dateiwert behalten", auch ein formwidriges Token), ist
     * keine Eingabe - er bleibt gemeldet, und das Speichern geht. Bis 1.1.45 blockierte er jedes Speichern. */
    $ro_unv = is_array($cfg) ? ro_lade_unveraendert($cfg) : array();
    foreach ($cfg as $k => $v) {
        if (in_array((string) $k, $ro_unv, true)) { continue; }
        if (!ro_wert_taugt($v)) {
            ro_log('Nicht gespeichert: der Wert von "' . $k . '" traegt Steuerzeichen '
                 . 'oder ist zu lang.');
            return false;
        }
        if (array_key_exists($k, ro_vorgaben())) {
            $grund = ro_wert_pruefen($k, $v);
            if ($grund !== '') {
                ro_log('Nicht gespeichert: unzulaessiger Wert bei "' . $k . '" - ' . $grund);
                return false;
            }
        }
    }
    $js = json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                            | JSON_UNESCAPED_SLASHES);
    if ($js === false) {
        return false;   /* ungueltiges UTF-8 - lieber gar nicht schreiben
                           als eine halbe Datei hinterlassen */
    }
    // Erst fragen, dann anlegen: mkdir() warnt auch mit @, wenn der Ordner
    // schon da ist, und ein eigener Fehler-Aufnehmer sieht diese Warnung.
    if (!is_dir(dirname($p['config']))) { @mkdir(dirname($p['config']), 0775, true); }
    // M3: der Stand VOR dem Schreiben - fuer Praefixwechsel, MQTT aus, ausgetragene Roboter.
    $vorher = ro_config();
    if (!ro_write_atomic($p['config'], $js, 0600)) { return false; }
    ro_mqtt_wechsel_vormerken($vorher, $cfg);
    // Gruppe 28 (1.1.23, N4, E-E17): Typ- oder Adresswechsel einer Geraetenummer verwirft ihre Zwischenspeicher.
    ro_wechsel_verwerfen($vorher, $cfg);
    /* C8 (Durchgang 01.10.2026): auch die Zweitschrift wird geprueft. Bis
     * 1.1.11 wurde ihr Rueckgabewert verworfen; scheiterte sie, blieb darin
     * ein altes Token, und ein Update spielte es zurueck. Die Konfiguration
     * selbst steht dann - deshalb kein Abbruch, aber eine Protokollzeile
     * (einmal, bis es wieder gelingt). */
    if (!ro_write_atomic($p['backup'], $js, 0600)) {
        ro_log_if_changed('zweitschrift', 'Die Zweitschrift ' . $p['backup'] . ' liess sich nicht schreiben - '
            . 'ein Update wuerde einen aelteren Stand zurueckspielen. Platz und Rechte im Ordner pruefen.');
    } elseif (is_file(ro_tmpdir() . '/last_zweitschrift.txt')) {
        @unlink(ro_tmpdir() . '/last_zweitschrift.txt');
    }
    if ($leeren) { ro_cache_leeren(); }
    return true;
}

/* ==================================================================
 * Lade-Beanstandungen (1.1.46; Regeln/05, Sicherungsmodul 1.3.0)
 *
 * ro_config() setzt fuer einen Block, der kein Feld ist, die Vorgabe ein und bringt die Automatik in Form (ungueltige
 * Werte -> Vorgabe, ungueltige Nummern und Raeume fallen weg). Das bleibt - aber jede solche Ersetzung wird gemeldet
 * (Reiter Test rot, Seite gelb, einmal ins Protokoll) und nie in die Datei zurueckgeschrieben; ebenso jeder gespeicherte
 * Wert, den die Pruefung der Sicherung (ro_wert_pruefen()) abweisen wuerde.
 * ================================================================== */

/** Die rohen Werte von robo.json (ohne jede Normierung), null = keine lesbare Datei. Schreibt nichts. */
function ro_lade_roh()
{
    $p = ro_paths();
    clearstatcache(true, $p['config']);
    $roh = is_file($p['config']) ? trim((string) @file_get_contents($p['config'])) : '';
    $d = ($roh !== '' && $roh[0] === '{') ? json_decode($roh, true) : null;
    return is_array($d) ? $d : null;
}

/** Die Beschreibung fuer die Lade-Beanstandungen; geheim sind Kennwort und miIO-Token je Roboter und die Sprechtoken
 *  (aktionstoken immer). $maskiert = false fuer Vergleich, Schreiben und den Reiter Test (er maskiert bei der Ausgabe). */
function ro_lade_b($maskiert = true)
{
    $b = ro_sicherung_beschreibung();
    $b['geheim'] = array_merge(array('robots[].pass', 'robots[].token'),
                               array_map(function ($n) { return 'tts.' . $n; }, ansage_geheim()));
    $b['e'] = $maskiert ? 'rb_e' : function ($s) { return (string) $s; };
    return $b;
}

/** Der verwendete Stand mit dem Sprachblock, wie er im Betrieb gilt (ein ungueltiger als 'aus'). */
function ro_lade_verwendet($cfg = null)
{
    if (!is_array($cfg)) { $cfg = ro_config(false); }
    if (is_array($cfg) && array_key_exists('tts', $cfg)) { $cfg['tts'] = ro_tts($cfg); }
    return $cfg;
}

/** Die Lade-Beanstandungen: rohe Dateiwerte gegen den verwendeten Stand ($cfg, sonst ro_config(false)). */
function ro_lade_beanstandungen($cfg = null, $maskiert = true)
{
    $d = ro_lade_roh();
    if ($d === null) { return array(); }
    return sicherung_lade_beanstandungen(ro_lade_b($maskiert), $d, ro_lade_verwendet($cfg));
}

/** Vor dem Schreiben: jedes beanstandete Feld, das $cfg nicht geaendert hat, bekommt seinen Dateiwert zurueck. */
function ro_lade_behalten(array $cfg)
{
    $d = ro_lade_roh();
    if ($d === null) { return $cfg; }
    $v = ro_lade_verwendet();
    list($cfg, ) = sicherung_lade_behalten($cfg, $d, $v, sicherung_lade_beanstandungen(ro_lade_b(false), $d, $v));
    return $cfg;
}

/** Die Schluessel der obersten Ebene, die beim Laden beanstandet sind und in $cfg genau ihren Dateiwert tragen
 *  ("Dateiwert behalten"): keine Eingabe - die Wachen beim Speichern pruefen sie nicht (Kennung S). */
function ro_lade_unveraendert(array $cfg)
{
    $d = ro_lade_roh();
    if ($d === null) { return array(); }
    $aus = array();
    foreach (sicherung_lade_beanstandungen(ro_lade_b(false), $d, ro_lade_verwendet()) as $x) {
        if (!isset($x['pfad']) || !is_array($x['pfad']) || !isset($x['pfad'][0])) { continue; }
        $k = (string) $x['pfad'][0];
        if (array_key_exists($k, $cfg) && array_key_exists($k, $d) && sicherung_lade_gleich_tief($cfg[$k], $d[$k])) {
            $aus[$k] = $k;
        }
    }
    return array_values($aus);
}

/** Minutenlauf (bin/cron.php): fehlende Einstellungen eintragen, dann die Lade-Beanstandungen einmal melden.
 *  Rueckgabe wie ro_config_vervollstaendigen(). */
function ro_dienst_pflege()
{
    $r = ro_config_vervollstaendigen();
    ro_lade_melden(ro_lade_beanstandungen());     // Kennung D
    return $r;
}

/** Einmal je Aenderung ins Protokoll (nur Namen und Gruende, nie Werte). */
function ro_lade_melden(array $beanst)
{
    $d = ro_paths()['datadir'];
    if ($d === '' || (!is_dir($d) && !@mkdir($d, 0775, true))) { return; }
    if (sicherung_lade_melden_faellig($beanst, $d . '/lade_beanstandungen.merk')) {
        ro_log(sicherung_lade_protokollzeile($beanst));
    }
}

/** Leere Objekte des Rohtextes ($o, json_decode ohne true) im Feld $a wieder als Objekt fuehren (11.11.2026, Muster
 *  bw_json_leere_objekte() aus Bewaesserung 0.9.56), damit json_encode() sie als {} und nicht als [] schreibt - oben,
 *  verschachtelt und unter fremden Schluesseln. Nur fuer ro_config_vervollstaendigen(); das Speichern im Formular
 *  bleibt, wie es ist. */
function ro_json_leere_objekte($a, $o)
{
    if (!is_array($a)) { return $a; }
    if (is_object($o)) {
        if (!get_object_vars($o) && $a === array()) { return new stdClass(); }
        foreach ($a as $k => $v) {
            $ks = (string) $k;
            if (is_array($v) && property_exists($o, $ks)) { $a[$k] = ro_json_leere_objekte($v, $o->$ks); }
        }
    } elseif (is_array($o)) {
        foreach ($a as $k => $v) {
            if (is_array($v) && array_key_exists($k, $o)) { $a[$k] = ro_json_leere_objekte($v, $o[$k]); }
        }
    }
    return $a;
}

/**
 * Fehlende Einstellungen EINMAL mit ihrer Vorgabe in robo.json schreiben (1.1.36; Regeln/05, Bauform Docker NG
 * 1.3.7).
 *
 * Bis 1.1.35 ergaenzte ro_config() fehlende Schluessel nur im Speicher; in die Datei kamen sie erst beim naechsten
 * Speichern im Formular. Am Geraet gemessen 11.11.2026: in robo.json fehlte ansage_regeln (in den Vorgaben seit
 * 1.1.33). Aufgerufen vom Minutenlauf (bin/cron.php) nach seiner Sperre und vor dem ersten Lesen der
 * Konfiguration.
 *
 *  - nur mit LoxBerry-Wurzel (nicht im Archivmodus), nicht im Nur-Lesen-Betrieb (ro_config_erzeugen_erlauben()
 *    false: Endpunkt, Deinstallation) und nicht, solange eine frische Upgrade-Marke liegt (ro_upgrade_marke_frisch(),
 *    dieselbe Regel wie der Minutenlauf);
 *  - nur eine Datei, die ein JSON-Objekt ist und ein NICHT LEERES Aktionstoken traegt (das Merkwort; postinstall.sh
 *    legt {} an, ro_config() behandelt {} als leer). Eine fehlende, leere oder beschaedigte Datei ist Sache der
 *    Selbstheilung in ro_config(); aktionstoken selbst wird nie ergaenzt;
 *  - geschrieben werden die WERTE AUS DER DATEI, so wie sie dort stehen, plus die fehlenden Vorgaben - nicht das,
 *    was ro_config() daraus macht (notify und tts aufgefuellt, auto in geltender Form, ip-Altschluessel
 *    umgezogen). Fuer zwei Schluessel gilt die Lese-Regel aus ro_config(), nicht die Vorgabe: eine eingerichtete
 *    Datei ohne mqtt_enabled bekommt 0 (MQTT war dort ab Werk aus), ohne endpunkt_ein bekommt sie 1 (der
 *    Lesezweig war offen). Am Verhalten aendert das Eintragen damit nichts;
 *  - nur Schluessel aus ro_vorgaben(); das Speichern im Formular schreibt dieselben (es speichert ro_config()),
 *    ansage_regeln und ansage_token_herkunft eingeschlossen (dort ebenso mit der Vorgabe, wenn sie fehlen);
 *  - dieselben zwei Wachen wie ro_config_speichern() (ro_wert_taugt(), ro_wert_pruefen()): faellt ein Wert der
 *    Datei durch, wird GAR NICHTS geschrieben und der Grund einmal gemeldet - zurechtgebogen wird nichts;
 *  - fremde Schluessel bleiben stehen; geschrieben wird nur, wenn etwas fehlt; Weg, Rechte (0600) und Zweitschrift
 *    wie in ro_config_speichern(), aber ohne dessen Nachlauf (Altwerte vormerken, Zwischenspeicher leeren): es
 *    aendert sich kein geltender Wert. Eine Protokollzeile mit den Namen, nie mit Werten.
 *
 * Rueckgabe: array('stand' => ohne_wurzel|nur_lesen|ruht|ohne_datei|ohne_merkwort|ungueltig|vollstaendig|
 *                  ergaenzt|fehler, 'schluessel' => Namen der eingetragenen bzw. fehlenden Schluessel)
 */
function ro_config_vervollstaendigen()
{
    $p = ro_paths();
    if ($p['lbhome'] === '') {
        return array('stand' => 'ohne_wurzel', 'schluessel' => array());
    }
    if (!ro_config_erzeugen_erlauben()) {
        return array('stand' => 'nur_lesen', 'schluessel' => array());
    }
    if (ro_upgrade_marke_frisch()) {
        return array('stand' => 'ruht', 'schluessel' => array());
    }
    clearstatcache(true, $p['config']);
    if (!is_file($p['config'])) {
        return array('stand' => 'ohne_datei', 'schluessel' => array());
    }
    $roh = trim((string) @file_get_contents($p['config']));
    $datei = ($roh !== '' && $roh[0] === '{') ? json_decode($roh, true) : null;
    if (!is_array($datei) || !isset($datei['aktionstoken']) || !is_string($datei['aktionstoken'])
        || trim($datei['aktionstoken']) === '') {
        return array('stand' => 'ohne_merkwort', 'schluessel' => array());
    }
    $lese_regel = array('mqtt_enabled' => 0, 'endpunkt_ein' => 1);
    $fehlend = array();
    foreach (ro_vorgaben() as $k => $w) {
        if ($k === 'aktionstoken' || array_key_exists($k, $datei)) {
            continue;
        }
        $datei[$k] = array_key_exists($k, $lese_regel) ? $lese_regel[$k] : $w;
        $fehlend[] = $k;
    }
    if (!$fehlend) {
        return array('stand' => 'vollstaendig', 'schluessel' => array());
    }
    /* 1.1.46 (Entscheidung des Hausherrn 24.11.2026, Punkt 5): auch bei einem ungueltigen Dateiwert wird vervollstaendigt -
     * geschrieben werden die WERTE AUS DER DATEI plus die fehlenden Schluessel; der ungueltige Wert bleibt also stehen
     * und wird weiter gemeldet (ro_lade_beanstandungen()). Bis 1.1.45 brach das Vervollstaendigen hier ab. */
    // Ein leeres Objekt der Datei ({}) bliebe nach json_decode(..., true) ein leeres Feld und kaeme beim Schreiben
    // als [] zurueck - die leeren Objekte des Rohtextes bleiben Objekte (11.11.2026). Erst NACH der Wertpruefung:
    // ro_wert_pruefen() verlangt fuer notify, tts und ansage_token_herkunft ein Feld und wiese ein Objekt ab.
    $datei = ro_json_leere_objekte($datei, json_decode($roh));
    $js = json_encode($datei, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($js === false || !ro_write_atomic($p['config'], $js, 0600)) {
        ro_log_if_changed('vervollstaendigen', 'Die Konfiguration liess sich nicht vervollstaendigen - '
            . $p['config'] . ' liess sich nicht schreiben (fehlend: ' . implode(', ', $fehlend) . ').');
        return array('stand' => 'fehler', 'schluessel' => $fehlend);
    }
    if (!ro_write_atomic($p['backup'], $js, 0600)) {
        ro_log_if_changed('zweitschrift', 'Die Zweitschrift ' . $p['backup'] . ' liess sich nicht schreiben - '
            . 'ein Update wuerde einen aelteren Stand zurueckspielen. Platz und Rechte im Ordner pruefen.');
    } elseif (is_file($p['tmp'] . '/last_zweitschrift.txt')) {
        @unlink($p['tmp'] . '/last_zweitschrift.txt');
    }
    // Die Bremse der Fehlerzeile zuruecksetzen - ueber $p['tmp'], ohne den Zwischenordner anzulegen.
    if (is_file($p['tmp'] . '/last_vervollstaendigen.txt')) {
        @unlink($p['tmp'] . '/last_vervollstaendigen.txt');
    }
    ro_log('Konfiguration vervollstaendigt: ' . count($fehlend) . ' fehlende Einstellung(en) mit der Vorgabe '
        . 'eingetragen (' . implode(', ', $fehlend) . ').');
    return array('stand' => 'ergaenzt', 'schluessel' => $fehlend);
}

/** Zwischenspeicher der Zustaende wegraeumen - ueber ro_paths(), nicht ueber
 *  einen fest verdrahteten Pfad. */
function ro_cache_leeren()
{
    // M2: auch das gesendete MQTT-Abbild - nach jedem Speichern geht der volle Satz hinaus.
    foreach (array('state_*.json', 'stumm_*', 'segments_*.json', 'caps_*.json', 'info_*.json',
                   'mqtt_gesendet_*.json') as $muster) {
        foreach (glob(ro_tmpdir() . '/' . $muster) ?: array() as $g) { @unlink($g); }
    }
}

/**
 * Taugt ein Wert ueberhaupt fuer eine Zeile?
 *
 * Die erste der beiden Wachen aus dem Hausstandard. Sie fragt nicht, ob der
 * Wert richtig ist, sondern ob er Schaden anrichten kann: ein Zeilenumbruch im
 * Themenpraefix erzeugt beim MQTT-Gateway eine zweite publish-Zeile, ein
 * Nullbyte zerlegt jede Datei.
 */
function ro_wert_taugt($v)
{
    if (is_array($v)) {
        foreach ($v as $x) { if (!ro_wert_taugt($x)) { return false; } }
        return true;
    }
    if (is_object($v) || is_bool($v) || is_null($v) || is_int($v) || is_float($v)) { return true; }
    if (!is_string($v)) { return false; }
    if (strlen($v) > 4096) { return false; }
    return preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $v) !== 1;
}

/**
 * Die zweite Wache: taugt der Wert fuer DIESEN Schluessel?
 *
 * Gegen dieselbe Positivliste, die auch das Formular benutzt - eine zweite
 * Wahrheit ueber zulaessige Werte gibt es nicht.
 *
 * Bis 1.0.14 wurden nur die SCHLUESSEL geprueft. Gemessen gingen
 * robots="kein Feld", cache_sec="abc", tts=null und notify=5 mit null
 * Beanstandungen durch, obwohl der Kopfkommentar "NICHTS durchgehen lassen"
 * versprach.
 *
 * Rueckgabe: '' wenn in Ordnung, sonst der Grund.
 */
function ro_wert_pruefen($schluessel, $wert)
{
    if ($schluessel === 'meldung') {     // 1.1.46: Block der Meldungen an SignalBot (gemeinsames Modul meldung.php)
        $f = meld_block_pruefen($wert, ro_meld_anlaesse());
        return $f ? meld_beanstandung_text($f[0], ro_meld_k()) : '';
    }
    if ($schluessel === 'schaubild') { return schaubild_block_ok($wert) ? '' : ro_t('GRUND.LISTE'); }
    /* C7 (Durchgang 01.10.2026, Bauart E): ERST der Typ, dann das Muster.
     * Bis 1.1.11 wurde vor jedem Muster mit (string) oder (int) umgewandelt -
     * eine Liste wurde zu "Array" oder 1, und 7 von 9 kaputten Sicherungen
     * gingen durch (robots[0].ip als Liste -> "R1 (Array:..)", mqtt_topic als
     * Liste -> Themen unter Array/..., leeres Aktionstoken -> 403 an jeder
     * Loxone-Adresse; in WSL und unter 7.4/8.5 gemessen, Code-Pruefer t5/t6).
     * Zahlen: eine ganze Zahl oder eine reine Ziffernfolge, nichts anderes
     * ("80abc" ist kein Port). U12: die Gruende kommen aus der Sprachdatei. */
    switch ($schluessel) {
        case 'robots':
            if (!is_array($wert)) { return ro_t('GRUND.LISTE'); }
            // Nachbau 27.10.: bis zu RO_ROBOTER_MAX (5) Zeilen; bis zur Probe 1.1.23 hoechstens 2.
            if (count($wert) > RO_ROBOTER_MAX) { return ro_t('GRUND.ROBOTER_MAX'); }
            foreach ($wert as $r) {
                if (!is_array($r)) { return ro_t('GRUND.ROBOTER_ZEILE'); }
                foreach (array_keys($r) as $k) {
                    // Gruppe 28 (1.1.23, E-E2/E-E3): dazu typ und token.
                    if (!in_array($k, array('nr', 'name', 'ip', 'port', 'user', 'pass', 'typ', 'token'), true)) {
                        return sprintf(ro_t('GRUND.ROBOTER_FELD'), $k);
                    }
                }
                foreach (array('name', 'ip', 'user', 'pass') as $k) {
                    if (isset($r[$k]) && !is_string($r[$k])) { return sprintf(ro_t('GRUND.TEXT'), $k); }
                }
                if (isset($r['ip']) && $r['ip'] !== '' && !preg_match('/^[\w\.\-]{1,253}\z/', $r['ip'])) {
                    return ro_t('GRUND.ADRESSE');
                }
                // Die Geraetenummer ist eine Adresse (seit 1.1.4) und wird
                // wie jeder andere Wert geprueft, nicht nur mitgenommen.
                if (isset($r['port']) && !ro_ganz_ok($r['port'], 1, 65535)) { return ro_t('GRUND.PORT'); }
                if (isset($r['nr']) && !ro_ganz_ok($r['nr'], 1, RO_ROBOTER_MAX)) { return ro_t('GRUND.NR'); }
                /* Gruppe 28 (1.1.23): Geraetetyp aus der Liste; Token leer oder 32 Hex - Grossbuchstaben werden
                 * angenommen (die Sicherung schreibt sie klein, wie das Formular, E-E3). */
                if (isset($r['typ']) && (!is_string($r['typ']) || !in_array($r['typ'], ro_robot_typen(), true))) {
                    return ro_t('GRUND.TYP');
                }
                if (isset($r['token']) && (!is_string($r['token']) || !preg_match('/^([0-9A-Fa-f]{32})?\z/', $r['token']))) {
                    return ro_t('GRUND.MIOT_TOKEN');
                }
            }
            return '';
        case 'cache_sec':
            return ro_ganz_ok($wert, 5, 300) ? '' : sprintf(ro_t('GRUND.BEREICH'), 5, 300);
        case 'warn_hours':
            return ro_ganz_ok($wert, 0, 200) ? '' : sprintf(ro_t('GRUND.BEREICH'), 0, 200);
        case 'warn_prozent':
            return ro_ganz_ok($wert, 0, 100) ? '' : sprintf(ro_t('GRUND.BEREICH'), 0, 100);
        case 'mqtt_enabled':
            return ((is_int($wert) || is_string($wert)) && in_array((string) $wert, array('0', '1'), true))
                   ? '' : ro_t('GRUND.NULL_EINS');
        case 'befehle_mqtt_ein':
        case 'befehle_mqtt_steuern':
        case 'endpunkt_ein':   // Gruppe 28 (1.1.23, E-E12): der Lesezweig fuer Loxone, 0 oder 1
            // Gruppe 2 (1.1.22): die beiden Haken der Befehlsbruecke - wie mqtt_enabled 0 oder 1.
            return ((is_int($wert) || is_string($wert)) && in_array((string) $wert, array('0', '1'), true))
                   ? '' : ro_t('GRUND.NULL_EINS');
        case 'mqtt_topic':
            return (is_string($wert) && preg_match('#^[\w\-]+(/[\w\-]+)*\z#', $wert))
                   ? '' : ro_t('GRUND.THEMA');
        case 'aktionstoken':
            /* Mindestens 8 Zeichen: ein leeres Token schaltet jede Loxone-
             * Adresse auf 403 (Klasse 10). Erzeugt werden 24 (ro_token_erzeugen). */
            return (is_string($wert) && preg_match('/^[A-Za-z0-9]{8,64}\z/', $wert))
                   ? '' : ro_t('GRUND.TOKEN');
        case 'notify':
            if (!is_array($wert)) { return ro_t('GRUND.LISTE'); }
            foreach ($wert as $k => $v) {
                if (!in_array($k, array('audio', 'push', 'fertig', 'fehler', 'material', 'ereignis', 'automatik'), true)) {     // 1.1.31: automatik
                    return sprintf(ro_t('GRUND.SCHALTER'), $k);
                }
                if (!((is_int($v) || is_string($v)) && in_array((string) $v, array('0', '1'), true))) {
                    return sprintf(ro_t('GRUND.SCHALTER_WERT'), $k);
                }
            }
            return '';
        case 'tts':
            /* Nr. 36 b, Stufe 2 (1.1.15): gegen die gemeinsame Sprachausgabe - dieselben Regeln wie das
             * Formular (ansage_formular_lesen()) und das Senden: Heimnetz fuer Adresse und Vorlage,
             * Zonen, Sprache aus zwei Buchstaben, Lautstaerken 1 bis 100, nur die angebotenen Ausgabe-
             * wege. Ein Teilblock (Sicherung einer aelteren Fassung) wird angenommen. Die Sprechtoken
             * einer Sicherungsdatei weist ro_sicherung_tts_mangel() schon vorher ab (seit 1.1.39). */
            if (!is_array($wert)) { return ro_t('GRUND.LISTE'); }
            $g = '';
            if (ansage_wert_pruefen($wert, $g, ro_tts_wege()) === null) {
                return ansage_kennung_text($g, ro_ansage_k());
            }
            return '';
        case 'auto':     // 1.1.31: Automatik "alle weg"
            return ro_auto_pruefen($wert);
        case 'ansage_regeln':     // 1.1.33: gegen den Stamm, wie ro_sicherung_lesen()
            $g = '';
            return ansage_regeln_wert($wert, $g) !== null ? ''
                : ansage_kennung_text($g !== '' ? $g : 'M_R_BLOCK', ro_ansage_k());
        case 'ansage_token_herkunft':     // 1.1.33: nur Namen der Sprechtoken mit dem Vermerk 'nachbar'
            if (!is_array($wert)) { return ro_t('GRUND.LISTE'); }
            foreach ($wert as $hk => $hv) {
                if (!in_array((string) $hk, array_values(ansage_token_felder()), true) || $hv !== 'nachbar') {
                    return ro_t('GRUND.UNBEKANNT');
                }
            }
            return '';
    }
    return ro_t('GRUND.UNBEKANNT');
}

/** Eine ganze Zahl im Bereich - als int oder reine Ziffernfolge (C7). */
function ro_ganz_ok($w, $min, $max)
{
    if (is_int($w)) {
        $z = $w;
    } elseif (is_string($w) && preg_match('/^-?[0-9]{1,9}\z/', $w)) {
        $z = (int) $w;
    } else {
        return false;
    }
    return $z >= $min && $z <= $max;
}

/**
 * 1.1.39: Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul
 * (sicherung.php neben dieser Bibliothek, Abschrift der Stammfassung
 * Werkzeuge/gemeinsam/sicherung.php; Auftrag des Hausherrn 12.11.2026). Lesen,
 * Pruefen und Zurueckspielen macht das Modul; bis 1.1.38 stand hier eine eigene
 * Schleife (ro_sicherung_lesen()): ein unbekannter Schluessel - oben wie in den
 * Bloecken robots, notify, tts, auto und ansage_regeln - wies die ganze Datei ab,
 * eine Datei ohne Kennzeichen oder mit dem eines anderen Plugins wurde gelesen
 * wie eine eigene, und ein leerer Wert wurde beanstandet (gemessen 15.11.2026 an
 * 1.1.38 mit Werkzeuge/sicherung_pruefstand.py --profil ist, Klasse A).
 *
 * Seither: der Kopf traegt _plugin = 'LoxBerry-Plugin-Saugroboter-Valetudo'
 * (Name des Repositorys; bis 1.1.38 gab es kein Kennzeichen) und _fassung; eine
 * Datei mit fremdem Kennzeichen wird abgewiesen, eine ohne nur dann gelesen,
 * wenn sie eine aeltere eigene Sicherung ist (ro_sicherung_alt_erkennen(), ab
 * 1.1.2); unbekannte Schluessel oben und in den Bloecken werden verworfen und
 * mit Namen gemeldet; ein leerer Wert ueberschreibt keinen bestehenden (in den
 * Eintraegen der Roboterliste nicht: sie hat keinen Zuordnungsschluessel, ein
 * leeres Kennwort bleibt dort leer wie bisher).
 *
 * Wie bisher: jeder Wert geht durch ro_sicherung_wert_mangel() (Form ueber
 * ro_wert_taugt(), Regel ueber ro_wert_pruefen() - dieselbe Positivliste wie
 * das Formular); der Block tts durch ansage_wert_pruefen() (eine Datei mit
 * Sprechtoken wird abgewiesen); ein leeres Aktionstoken ohne gespeichertes wird
 * beanstandet; eine halb gueltige Datei aendert nichts, alle Beanstandungen
 * werden gesammelt; der Vermerk ansage_token_herkunft kommt nie aus einer Datei
 * und behaelt seinen geltenden Wert (Modul 1.2.1); die geltenden Sprechtoken
 * bleiben.
 *
 * Was fehlen darf (Regeln/05 Punkt 6, Entscheidung des Hausherrn 12.11.2026
 * "Ja, behalten"): ro_spaet_schluessel() und ro_spaet_geltend() behalten den
 * geltenden Wert und werden genannt, ebenso die Liste der weiteren Ziele im Block
 * tts. Bis 1.1.38 gingen befehle_mqtt_ein, befehle_mqtt_steuern, auto und
 * ansage_regeln dabei auf die Werkseinstellung.
 */
function ro_sicherung_beschreibung()
{
    $p = ro_paths();
    $tts_s = array_merge(array_keys(ansage_vorgaben()), ansage_geheim());
    $tts_knoten = array();
    if (ro_mit_zielen()) {
        $tts_s[] = 'ziele';
        $tts_knoten['ziele'] = sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein')) + array('fehlt' => 'behalten');
    }
    $schluessel = array(
        'robots' => sicherung_liste(array('nr', 'name', 'ip', 'port', 'user', 'pass', 'typ', 'token')) + array(
            'wandeln' => 'ro_sicherung_roboter_klein'),
        'notify' => sicherung_block(array('audio', 'push', 'fertig', 'fehler', 'material', 'ereignis', 'automatik')),
        'meldung' => meld_sicherung_knoten(ro_meld_anlaesse(), ro_meld_k()),     // 1.1.46
        'schaubild' => schaubild_sicherung_knoten(array('t' => 'ro_t')),
        'tts' => sicherung_block($tts_s, $tts_knoten) + array(
            'sichern' => 'ansage_sicherung_bereinigen',
            'pruefen' => function ($w, $k = '', $neu = null, $roh = null) {
                return ro_sicherung_tts_mangel($w, $roh);
            },
            'wandeln' => function ($w) {
                /* gepruefte Form (Zahlen als Zahl) und fehlende Eintraege mit ihrer Vorgabe - wie bis 1.1.38 */
                $g = '';
                list($t) = ansage_vervollstaendigen((array) ansage_wert_pruefen($w, $g, ro_tts_wege()), 'musicserver');
                return $t;
            }),
        'auto' => sicherung_block(array_keys(ro_auto_vorgaben())),
        'ansage_regeln' => sicherung_block(array_keys(ansage_regeln_vorgaben())) + array(
            'wandeln' => function ($w) {
                $g = '';
                $r = ansage_regeln_wert($w, $g);
                return $r !== null ? $r : $w;
            }),
    );
    foreach (array_merge(ro_spaet_schluessel(), ro_spaet_geltend()) as $s) {
        if (!isset($schluessel[$s])) { $schluessel[$s] = array(); }
        $schluessel[$s]['fehlt'] = 'behalten';
    }
    return array(
        'kennzeichen' => 'LoxBerry-Plugin-Saugroboter-Valetudo',
        /* Der Kopftext wie bis 1.1.38: ro_sicherung_alt_erkennen() erkennt aeltere Sicherungen an seinem Anfang. */
        'hinweis' => ro_t('TEXT.SICH_HINWEIS_KOPF'),
        /* Die Fassung im Kopf kommt aus der Plugin-Datenbank bzw. plugin.cfg (sicherung_fassung_lesen()). */
        'home' => (string) $p['lbhome'], 'ordner' => (string) $p['plugin'],
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
        'vorgaben' => ro_vorgaben(),
        'schluessel' => $schluessel,
        'nie_aus_datei' => array('ansage_token_herkunft'),
        'pruefen' => function ($k, $w) {
            return ro_sicherung_wert_mangel($k, $w);
        },
        'warnung' => 'ro_sicherung_warnung_token',
        'uebersetzer' => 'ro_sicherung_alt_erkennen',
        'vorbereiten' => 'ro_sicherung_vorbereiten',
        'jetzt' => function () { return ro_config(); },
        't' => 'ro_t',
        'e' => 'rb_e',
    );
}

/**
 * 1.1.39: Ein Wert der Sicherung - Form (ro_wert_taugt()), Regel
 * (ro_wert_pruefen()). Ein leeres Aktionstoken erreicht diese Stelle nur, wenn
 * kein Token gespeichert ist (sonst bleibt das geltende, Regel 3 des Moduls) -
 * dann wird die Datei beanstandet wie bis 1.1.38: ein leeres Token schaltete
 * jede Loxone-Adresse auf 403. Rueckgabe: '' oder der Text, Namen maskiert.
 */
function ro_sicherung_wert_mangel($k, $w)
{
    if (!ro_wert_taugt($w)) {
        return sprintf(ro_t('TEXT.SICH_WERT'), rb_e((string) $k), ro_t('TEXT.SICH_STEUERZEICHEN'));
    }
    if ($k === 'aktionstoken' && $w === '') {
        return sprintf(ro_t('TEXT.SICH_WERT'), rb_e((string) $k), rb_e(ro_t('GRUND.TOKEN_LEER')));
    }
    /* 1.1.46: kein Praefix auf einem gemeinsamen Bereich unter haus/ (Regeln/07) - wie im Formular; nicht in
     * ro_wert_pruefen(), die bei jedem Speichern und im Cron alle Schluessel prueft. */
    if ($k === 'mqtt_topic' && is_string($w) && hb_bereich($w) !== '') {
        return sprintf(ro_t('TEXT.SICH_WERT'), rb_e((string) $k),
            rb_e(sprintf(ro_t('HAUSBEREICH.SICH_W'), hb_bereich($w))));
    }
    /* Auch der GRUND kann einen fremden Namen tragen (notify, tts, auto) - maskiert. */
    $g = ro_wert_pruefen((string) $k, $w);
    return $g === '' ? '' : sprintf(ro_t('TEXT.SICH_WERT'), rb_e((string) $k), rb_e($g));
}

/**
 * 1.1.39: Der Block tts. Eine Sicherung dieses Plugins traegt nie ein
 * Sprechtoken (Ansage-2/-3, seit 1.1.33 alle aus ansage_geheim()) - traegt die
 * DATEI eines, wird sie abgewiesen. Gemessen am Block, wie er in der Datei
 * steht ($roh), denn Regel 3 des Moduls setzt ein leeres Feld vorher auf den
 * geltenden Wert. Danach dieselbe Pruefung wie jeder andere Wert.
 */
function ro_sicherung_tts_mangel($w, $roh)
{
    $m = array();
    foreach (ansage_sicherung_mangel($roh) as $n) {
        if ($n === 'tts.alexa_token') { $m[] = ro_t('TEXT.SICH_ALEXA_TOKEN'); }
        elseif ($n === 'tts.google_token') { $m[] = ro_t('TEXT.SICH_GOOGLE_TOKEN'); }
        else { $m[] = sprintf(ro_t('TEXT.SICH_SPRECHTOKEN'), rb_e($n)); }
    }
    if ($m) { return $m; }
    return ro_sicherung_wert_mangel('tts', $w);
}

/** 1.1.39: Die Token der Roboterliste klein speichern, wie das Formular (Gruppe 28, 1.1.23, E-E3). */
function ro_sicherung_roboter_klein($w)
{
    if (!is_array($w)) { return $w; }
    foreach ($w as $i => $r) {
        if (is_array($r) && isset($r['token']) && is_string($r['token'])) { $w[$i]['token'] = strtolower($r['token']); }
    }
    return $w;
}

/**
 * 1.1.39: Eine Sicherung dieser Linie aus der Zeit vor dem Kennzeichen _plugin
 * (1.1.2 bis 1.1.38) traegt den lesbaren Kopf _hinweis, den nur der
 * Sichern-Knopf dieser Linie schreibt. Gemessen 15.11.2026 an allen Fassungen
 * 1.1.2 bis 1.1.38 im Arbeitsordner (Ordner und Archive): bis 1.1.22 fest im
 * Code, ab 1.1.23 aus TEXT.SICH_HINWEIS_KOPF; jeder Wortlaut beginnt mit einem
 * der beiden Anfaenge unten (deutsch bzw. englisch). Daran wird sie erkannt.
 * Eine Datei ganz ohne diesen Kopf wird abgewiesen (Entscheidung des Hausherrn
 * 12.11.2026). Rueckgabe: die Daten oder null.
 */
function ro_sicherung_alt_erkennen($d)
{
    if (!is_array($d) || !isset($d['_hinweis']) || !is_string($d['_hinweis'])) { return null; }
    foreach (array('Sicherung des LoxBerry-Plugins Saugroboter (Valetudo).',
                   'Backup of the LoxBerry plugin Saugroboter (Valetudo).') as $anfang) {
        if (strpos($d['_hinweis'], $anfang) === 0) { return $d; }
    }
    return null;
}

/**
 * 1.1.39 (Rueckruf 'warnung' des Moduls): eine Xiaomi-Zeile mit Adresse, aber
 * ohne Token wird nicht abgewiesen (Gruppe 28, 1.1.23, E-E3) - der Kopf nennt
 * sie. Bis 1.1.38 stand der Satz unter _warnung_token, seither in _warnung.
 */
function ro_sicherung_warnung_token($cfg)
{
    $ohne = array();
    foreach (ro_robots_aus($cfg) as $n => $r) {
        if ($r['typ'] === 'miot' && $r['token'] === '') { $ohne[] = $n; }
    }
    return $ohne ? array(sprintf(ro_t('TEXT.SICH_TOKEN_FEHLT_KOPF'), implode(', ', $ohne))) : array();
}

/**
 * 1.1.39 (Rueckruf 'vorbereiten' des Moduls): die geltenden Sprechtoken bleiben
 * (die Sicherung traegt keine), wie bis 1.1.38 ueber
 * ansage_sicherung_tokens_behalten().
 */
function ro_sicherung_vorbereiten($neu, $jetzt, $r)
{
    if (isset($neu['tts']) && is_array($neu['tts'])) {
        $neu['tts'] = ansage_sicherung_tokens_behalten($neu['tts'],
            (is_array($jetzt) && isset($jetzt['tts'])) ? $jetzt['tts'] : null);
    }
    return $neu;
}

/**
 * 1.1.39 (Rueckruf 'nachziehen' des Moduls): sagen, was mit dem Abruf
 * geschieht. Es gibt keinen Dienst, der neu zu starten waere: bin/cron.php
 * liest die Einstellungen in jedem Lauf neu, fuehrt die Abo-Datei des
 * MQTT-Gateways nach (ro_abo_datei()) und schaltet die Befehlsbruecke ueber ihren
 * Waechter (bb_waechter()). Ein leeres Aktionstoken in der Datei liess das
 * geltende stehen - das sagt der Satz wie bis 1.1.38. Rueckgabe: fertig
 * maskierte Saetze.
 */
function ro_sicherung_nachziehen($neu, $jetzt, $r)
{
    $h = array();
    if (in_array('aktionstoken', $r['leer_behalten'], true)) {
        $h[] = rb_e(ro_t('TEXT.SICH_TOKEN_BEHALTEN'));
    }
    $h[] = rb_e(ro_t('TEXT.SICH_DIENST_TAKT'));
    return $h;
}

/**
 * X-3 (Durchgang 01.10.2026): Welche Einstellungen wuerde das Zurueckspielen
 * der EIGENEN Sicherung abweisen? Seit 1.1.39 dieselbe Pruefung wie beim
 * Zurueckspielen ueber das gemeinsame Sicherungsmodul
 * (sicherung_selbstpruefung()) an genau der Datei, die "Einstellungen sichern"
 * liefert. Rueckgabe: Namen, nie Werte; leer heisst "wuerde angenommen".
 *
 * Der Fall, der hier anschlaegt: ein gespeicherter Wert, den eine aeltere
 * Fassung oder eine Handaenderung hinterlassen hat (gemessen: cache_sec=999 -
 * die Sicherung kam ohne Warnung, das Zurueckspielen wies sie ab,
 * Oberflaechen-Pruefer Fall 7).
 */
function ro_sicherung_warnung(array $aus)
{
    unset($aus['_warnung']);
    return sicherung_selbstpruefung(ro_sicherung_beschreibung(), $aus, ro_config());
}

/**
 * Was in die Sicherungsdatei geschrieben wird: der lesbare Kopf (_hinweis,
 * _plugin, _fassung, _stand, bei Bedarf _warnung) und alle Schluessel der
 * Vorgaben aus der geltenden Konfiguration, gebaut vom gemeinsamen
 * Sicherungsmodul (sicherung_bauen()). Nur bekannte Schluessel; die Sprechtoken
 * gehen nie mit (ansage_sicherung_bereinigen()), der Vermerk
 * ansage_token_herkunft auch nicht.
 */
function ro_sicherung_bauen($cfg = null)
{
    if (!is_array($cfg)) { $cfg = ro_config(); }
    return sicherung_bauen(ro_sicherung_beschreibung(), $cfg);
}

/**
 * Die laufende Fassung des Plugins.
 *
 * Die VERSION-Zeile der plugin.cfg wird ZEILENWEISE gelesen: LoxBerry
 * schreibt '#'-Kommentare, PHP erkennt seit 7.0 nur ';', und das
 * Ausrufezeichen in mancher plugin.cfg laesst parse_ini_file fuer die
 * GANZE Datei scheitern.
 */
function ro_pluginversion()
{
    /* 21.11.2026 (Fassung im Titel, Entscheidung des Hausherrn): aus dem gemeinsamen Stueck fassung.php,
     * fuer alle Linien gleich - LBSystem::pluginversion(<ordner>), Plugin-Datenbank ueber den Ordnernamen,
     * plugin.cfg des entpackten Archivs; nichts gefunden: ''. */
    require_once __DIR__ . '/fassung.php';
    return plugin_fassung(__DIR__);
}

/* ==================================================================
 * Konfigurationslage - fehlend UND fremd
 *
 *   fehlend   in den Vorgaben, nicht in der Datei   -> im Betrieb greift die Vorgabe
 *   fremd     in der Datei, nicht in den Vorgaben   -> wirkt nicht, und das ueberrascht
 *
 * Fremdes wird NICHT geloescht. Niemand weiss, ob dort der Rest einer
 * aelteren Fassung steht oder etwas, das der naechsten schon gehoert.
 * Genannt gehoert es trotzdem.
 * ================================================================== */
function ro_cfg_lage()
{
    $vorgaben = ro_vorgaben();
    $p = ro_paths();
    $datei = is_file($p['config'])
        ? (json_decode((string) @file_get_contents($p['config']), true) ?: array())
        : array();
    if (!is_array($datei)) { $datei = array(); }
    $fehlend = array_values(array_diff(array_keys($vorgaben), array_keys($datei)));
    $fremd   = array_values(array_diff(array_keys($datei), array_keys($vorgaben)));
    sort($fehlend); sort($fremd);
    return array('fehlend' => $fehlend, 'fremd' => $fremd, 'anzahl' => count($vorgaben));
}

/* ==================================================================
 * Selbstpruefung - beantwortet OHNE Loxone, ob die Einrichtung traegt
 *
 * ok = 1 Haken, 0 Kreuz, 2 Strich ("nicht feststellbar"). Ein Strich ist
 * ausdruecklich KEIN Haken: was nicht gemessen werden konnte, sagt das.
 * ================================================================== */
/**
 * Passen Reiterleiste, Bereiche und Positivliste zusammen?
 *
 * DER KOMMENTAR IN index.php VERSPRACH DAS BIS 1.1.3, UND ES GAB DIE PRUEFUNG
 * NICHT. Nachgewiesen am 04.09.2026 durch Rueckbau an einer Kopie: 'tab-log'
 * aus der Positivliste entfernt - der Reiter blieb in der Leiste stehen,
 * fuehrte aber auf die Einstellungen, und die ganze Prueflette blieb gruen
 * (hausstandard_pruefen.py gab byteweise dieselbe Ausgabe aus, Spalte tab
 * weiterhin ein Strich, Freigabetor "offene Spalten: keine").
 *
 * Zwei zu vergleichen genuegt nicht - eine Gegenprobe, die einen Namen aus
 * der Quelle entfernt, laesst den Reiter unerreichbar und die Pruefung gruen.
 * Deshalb ALLE DREI Stellen aus der gerenderten Datei selbst:
 *
 *   1. die Leiste       data-pane="tab-..."
 *   2. die Bereiche     id="tab-..."
 *   3. die Positivliste $rb_reiterliste = array('tab-...', ...)
 *
 * Rueckgabe: array(gefunden je Stelle, fehlend, ueberzaehlig). Ist die Datei
 * nicht lesbar, wird das GESAGT und nicht als "in Ordnung" gewertet.
 */
/** Wo liegt die Oberflaechendatei? EINE Stelle fuer alle Pruefzeilen,
 *  die an ihr messen. */
function ro_oberflaeche_datei()
{
    $p = ro_paths();
    $kandidaten = array();
    if ($p['lbhome'] !== '') {
        $kandidaten[] = $p['lbhome'] . '/webfrontend/htmlauth/plugins/' . $p['plugin'] . '/index.php';
    }
    $kandidaten[] = dirname(dirname(__DIR__)) . '/webfrontend/htmlauth/index.php';
    foreach ($kandidaten as $k) { if (is_file($k)) { return $k; } }
    return '';
}

function ro_reiterlage()
{
    $datei = ro_oberflaeche_datei();
    if ($datei === '') {
        return array('lesbar' => false, 'leiste' => array(), 'bereiche' => array(),
                     'liste' => array(), 'fehlend' => array(), 'ueberzaehlig' => array());
    }
    $t = (string) @file_get_contents($datei);
    preg_match_all('/data-pane="(tab-[a-z0-9]+)"/', $t, $m1);
    preg_match_all('/id="(tab-[a-z0-9]+)"/', $t, $m2);
    $liste = array();
    if (preg_match('/\$rb_reiterliste\s*=\s*array\(([^)]*)\)/', $t, $m3)) {
        preg_match_all("/'(tab-[a-z0-9]+)'/", $m3[1], $m4);
        $liste = $m4[1];
    }
    $leiste = array_values(array_unique($m1[1]));
    $bereiche = array_values(array_unique($m2[1]));
    $liste = array_values(array_unique($liste));
    sort($leiste); sort($bereiche); sort($liste);
    return array(
        'lesbar' => true,
        'leiste' => $leiste, 'bereiche' => $bereiche, 'liste' => $liste,
        // Was in der Leiste steht, muss einen Bereich UND einen Listeneintrag haben.
        'fehlend' => array_values(array_unique(array_merge(
            array_diff($leiste, $bereiche), array_diff($leiste, $liste)))),
        // Und umgekehrt: kein Bereich und kein Listeneintrag ohne Reiter.
        'ueberzaehlig' => array_values(array_unique(array_merge(
            array_diff($bereiche, $leiste), array_diff($liste, $leiste)))),
    );
}

/**
 * U9 (Durchgang 01.10.2026): Tragen alle Formulare der Oberflaeche das
 * Merkmal, und setzt der Server sm-active? Gezaehlt in der EIGENEN Datei
 * (Regeln/04, Pflichtzeilen): jedes <form>...</form> muss rb_fmt() tragen,
 * jeder Reiter der Positivliste muss die serverseitige Bedingung genau
 * zweimal haben (Leiste und Bereich).
 * Rueckgabe: array('lesbar', 'formulare', 'mit_merkmal', 'ohne_active' => Liste).
 */
function ro_formularlage()
{
    $datei = ro_oberflaeche_datei();
    $aus = array('lesbar' => false, 'formulare' => 0, 'mit_merkmal' => 0, 'ohne_active' => array());
    if ($datei === '') { return $aus; }
    $t = (string) @file_get_contents($datei);
    if ($t === '') { return $aus; }
    $aus['lesbar'] = true;
    preg_match_all('#<form\b.*?</form>#s', $t, $m);
    $aus['formulare'] = count($m[0]);
    foreach ($m[0] as $f) {
        if (strpos($f, 'rb_fmt()') !== false) { $aus['mit_merkmal']++; }
    }
    $rl = ro_reiterlage();
    foreach ($rl['liste'] as $tab) {
        $n = substr_count($t, "\$rb_tab === '" . $tab . "' ? ' sm-active'");
        if ($n !== 2) { $aus['ohne_active'][] = $tab; }
    }
    return $aus;
}

/** Der Port des LoxBerry-Webservers (general.json, Webserver.Port), sonst 80. */
function ro_webport()
{
    /* Nr. 36 b, Stufe 1: gemeinsame Sprachausgabe (Webserver.Port oder
     * WEBSERVER.Port, 1 bis 65535, sonst 80); einmal je Prozess gelesen wie
     * bisher. */
    static $port = null;
    if ($port !== null) { return $port; }
    $p = ro_paths();
    $port = ansage_webport($p['general']);
    return $port;
}

/**
 * U9: Antwortet der eigene Endpunkt? Ein echter Aufruf ?selftest=1 auf
 * 127.0.0.1 (loest nichts aus). Findet die getrennten Baeume, die keine
 * Leseprobe sieht. Rueckgabe array(Stand 1/0, Text).
 */
function ro_endpunkt_probe($token)
{
    $url = 'http://127.0.0.1' . (ro_webport() === 80 ? '' : ':' . ro_webport())
         . ro_endpunkt_pfad(array('selftest' => 1, 'token' => $token));
    list($r, $code) = ro_http($url, array('method' => 'GET', 'timeout' => 3, 'ignore_errors' => true,
        'follow_location' => 0, 'user_agent' => 'LoxBerry Saugroboter Selbstpruefung'));
    $z = trim((string) strtok((string) $r, "\n"));
    if ($code === 200 && strpos($z, 'SELFTEST;OK=1') === 0) {
        return array(1, sprintf(ro_t('PRUEF.ENDPUNKT_OK'), ro_endpunkt_pfad()));
    }
    $z = substr((string) preg_replace('/[^A-Za-z0-9;=_.:\-]/', '', $z), 0, 60);
    return array(0, sprintf(ro_t('PRUEF.ENDPUNKT_FEHL'), $code > 0 ? 'HTTP ' . $code : ro_t('PRUEF.KEINE_ANTWORT'),
        $z !== '' ? $z : '-'));
}

/**
 * $opt['test_offen']: der Reiter Test ist der aktive - nur dann werden
 * Aufrufe gemacht, die warten koennen (eigener Endpunkt, Alexa-NG). Der
 * Reiter Test wird bei JEDEM Seitenaufbau mitgerendert.
 */
function ro_selbsttest($opt = array())
{
    $test_offen = !empty($opt['test_offen']);
    $cfg = ro_config();
    $z = array();
    $add = function ($schluessel, $ok, $text) use (&$z) {
        $z[] = array('bez' => $schluessel, 'ok' => (int) $ok, 'text' => (string) $text);
    };

    // 1.1.46: faellt das Themen-Praefix auf einen gemeinsamen Bereich unter haus/ (Regeln/07)?
    $ro_hb = ro_pruef_praefix_haus($cfg);
    $add('HAUSBEREICH.F_TEST', $ro_hb[0] === -1 ? 2 : $ro_hb[0], $ro_hb[1]);
    $robots = ro_robots();
    $add('PRUEF.ROBOTER', $robots ? 1 : 0, (string) count($robots));
    $add('PRUEF.TOKEN', trim((string) $cfg['aktionstoken']) !== '' ? 1 : 0, '');

    $erreicht = 0; $modelle = array(); $unbekannt = array();
    $evlesbar = 0; $evzahl = 0; $evgeprueft = 0;
    $ro_bil_zustaende = array();
    foreach (array_keys($robots) as $n) {
        $st = ro_state($n);
        $ro_bil_zustaende[$n] = $st;
        if ($st['ok']) { $erreicht++; }
        /* Aus dem schon geholten Zustand, nicht aus einer neuen Abfrage:
         * der Reiter Test wird bei JEDEM Seitenaufbau mitgerendert. */
        if (array_key_exists('evlesbar', $st)) {
            $evgeprueft++;
            if ($st['evlesbar']) { $evlesbar++; $evzahl += (int) $st['event']; }
        }
        $i = ro_robotinfo($n);
        if (!empty($i['modell'])) {
            $modelle[] = trim($i['hersteller'] . ' ' . $i['modell'])
                       . ($i['valetudo'] !== '' ? ' / Valetudo ' . $i['valetudo'] : '');
        }
        foreach ((array) $st['material_fremd'] as $f) { $unbekannt[$f] = 1; }
    }
    /* U7 (Durchgang 01.10.2026): kein Urteil ueber eine leere Menge. Ohne
     * Roboter stand hier ein Kreuz "0/0" (Oberflaechen-Pruefer Fall 10). */
    if (!$robots) {
        $add('PRUEF.ERREICHBAR', 2, ro_t('PRUEF.KEIN_ROBOTER'));
    } else {
        $add('PRUEF.ERREICHBAR', ($erreicht === count($robots)) ? 1 : ($erreicht > 0 ? 2 : 0),
            $erreicht . '/' . count($robots));
    }
    $add('PRUEF.MODELL', $modelle ? 1 : 2, implode(', ', $modelle));

    /* Welche Faehigkeiten meldet der erste VALETUDO-Roboter? Gruppe 28 (1.1.23, S8): seine Nummer, nicht die feste 1
     * (eine Anlage mit nur Roboter 2 fragte bis 1.1.22 ins Leere); der T12 hat die feste Liste ro_miot_befehle(). */
    $ro_v1 = 0;
    foreach ($robots as $ro_vn => $ro_vr) { if ($ro_vr['typ'] === 'valetudo') { $ro_v1 = $ro_vn; break; } }
    $caps = $ro_v1 ? ro_capabilities($ro_v1) : array();
    $add('PRUEF.FAEHIGKEITEN', $caps ? 1 : 2, (string) count($caps));
    foreach (array('MapSegmentationCapability' => 'PRUEF.RAEUME',
                   'FanSpeedControlCapability' => 'PRUEF.SAUGSTUFE',
                   'ConsumableMonitoringCapability' => 'PRUEF.VERBRAUCH',
                   'AutoEmptyDockManualTriggerCapability' => 'PRUEF.ABSAUGEN') as $cap => $schl) {
        $kann = $caps ? in_array($cap, $caps, true) : null;
        $add($schl, $kann === null ? 2 : ($kann ? 1 : 0), '');
    }

    /* Verbrauchsteile, die dieses Plugin nicht kennt - nennen, nicht
     * verschlucken. UND NICHT UEBER EINE LEERE MENGE URTEILEN: ohne
     * eingerichteten Roboter laeuft die Schleife oben gar nicht, $unbekannt
     * bleibt leer, und bis 1.1.3 meldete die Zeile dann einen Haken - genau
     * beim Neueinrichten, wenn man auf die Selbstpruefung angewiesen ist. */
    if (!$robots || $erreicht === 0) {
        $add('PRUEF.MATFREMD', 2, ro_t('PRUEF.NICHTS_GEMESSEN'));
    } else {
        $add('PRUEF.MATFREMD', $unbekannt ? 0 : 1, implode(', ', array_keys($unbekannt)));
    }
    /* 1.1.37: Werte im Feldbereich, abgewiesene Rohwerte der Reinigungsbilanz (Befund saugrobo_dauer 29901010). */
    list($ro_bil_s, $ro_bil_t) = ro_bilanz_pruefen($ro_bil_zustaende);
    $add('PRUEF.BILANZ', $ro_bil_s, $ro_bil_t);

    /* Laeuft der Cron?
     *
     * Drei Ausgaenge, und der mittlere ist neu: bis 1.1.3 bekam ein Alter ueber
     * 180 Sekunden den Ausgang 2 = Strich, und die Legende sagt "Strich = nicht
     * feststellbar". 19227 Sekunden sind aber gemessen, nicht unfeststellbar -
     * ein stehender Cron sah damit aus wie ein Messproblem. Strich bleibt nur
     * fuer den Fall, dass noch nie ein Lauf stattfand. */
    $alter = ro_lauf_alter();
    if ($alter < 0) {
        $add('PRUEF.CRON', 2, ro_t('PRUEF.CRON_NIE'));
    } else {
        $add('PRUEF.CRON', $alter <= 180 ? 1 : 0, $alter . ' s');
    }

    // MQTT
    $g = ro_mqtt_gateway_info();
    if (empty($cfg['mqtt_enabled'])) {
        $add('PRUEF.MQTT', 2, ro_t('PRUEF.MQTT_AUS'));
    } else {
        $add('PRUEF.MQTT', $g === null ? 2 : ($g['autostart'] ? 1 : 0),
            $g === null ? '' : ('V' . (int) $g['fassung']));
    }
    /* Nachtwelle N3 (1.1.25): stehen unter Gateway V2 die Haken der Hakenliste (und "Noncached" bei den mit N
     * markierten) in config/system/subscriptions.json? Liest nur eine Datei. */
    list($v2_ok, $v2_txt) = ro_mqtt_v2_haken_lage($cfg);
    $add('PRUEF.V2', $v2_ok, $v2_txt);

    // Konfigurationslage
    $lage = ro_cfg_lage();
    if ($lage['fremd']) {
        $add('PRUEF.KONFIG', 0, sprintf(ro_t('PRUEF.KONFIG_FREMD'), implode(', ', $lage['fremd'])));
    } elseif ($lage['fehlend']) {
        $add('PRUEF.KONFIG', 2, sprintf(ro_t('PRUEF.KONFIG_FEHLT'),
            count($lage['fehlend']), $lage['anzahl'], implode(', ', $lage['fehlend'])));
    } else {
        $add('PRUEF.KONFIG', 1, sprintf(ro_t('PRUEF.KONFIG_VOLL'), $lage['anzahl']));
    }

    /* U8 (Durchgang 01.10.2026): Ist die Konfiguration heil? Aus
     * ro_cfg_zustand() - dem ERSTEN Befund dieses Prozesses, den eine
     * Selbstheilung nicht ueberschreibt. Bis 1.1.11 wurde er gesetzt und nie
     * gelesen; eine aus der Zweitschrift geheilte Datei zeigte nur einen
     * Haken (Oberflaechen-Pruefer Fall 11). Liegt eine .kaputt-Datei, steht
     * das auch in jedem spaeteren Aufruf. */
    $cz = ro_cfg_zustand();
    $kp = ro_paths();
    $kaputt_da = is_file($kp['config'] . '.kaputt');
    if ($cz === 'aus der Zweitschrift' || $cz === 'kaputt') {
        $add('PRUEF.HEIL', 0, ro_t($cz === 'kaputt' ? 'PRUEF.HEIL_KAPUTT' : 'PRUEF.HEIL_ZWEITSCHRIFT'));
    } elseif ($kaputt_da) {
        $add('PRUEF.HEIL', 2, sprintf(ro_t('PRUEF.HEIL_KAPUTT_LIEGT'),
            basename($kp['config']) . '.kaputt', date('d.m.Y H:i', (int) @filemtime($kp['config'] . '.kaputt'))));
    } elseif ($cz === 'fehlt' || $cz === 'leer') {
        $add('PRUEF.HEIL', 2, ro_t('PRUEF.HEIL_LEER'));
    } else {
        $add('PRUEF.HEIL', 1, ro_t('PRUEF.HEIL_OK'));
    }

    // Die eigene Vorlage: wohlgeformt?
    if (function_exists('simplexml_load_string')) {
        list(, $inhalt) = ro_vorlage(1);
        $add('PRUEF.VORLAGE', (@simplexml_load_string($inhalt) === false) ? 0 : 1, '');
    } else {
        $add('PRUEF.VORLAGE', 2, '');
    }

    /* Trifft jede Befehlserkennung genau eine Stelle?
     *
     * Geprueft wird die WIRKUNG, nicht die Schreibweise: der Suchtext aus
     * ro_check() wird auf die ECHTE Antwortzeile losgelassen. Genau das ist
     * der Punkt, an dem FILTER und DOCKFILTER auseinandergehalten werden
     * muessen - ohne das fuehrende Semikolon traefe FILTER= zuerst in
     * DOCKFILTER=. */
    $probe = ro_state(1);
    $zeile = ro_zeile($probe, 1);
    $doppelt = array();
    foreach (array_keys(ro_felder()) as $feld) {
        if (substr_count($zeile, ';' . $feld . '=') !== 1) { $doppelt[] = $feld; }
    }
    $add('PRUEF.SUCHTEXT', $doppelt ? 0 : 1,
        $doppelt ? implode(', ', $doppelt) : (string) count(ro_felder()));

    /* Kann die Ereignisliste ueberhaupt gelesen werden? Ohne diese Zeile ist
     * EVENT=0 eine Behauptung: bis 1.1.5 sah "nicht gelesen" genauso aus wie
     * "nichts los", und der Fehler lag ein Jahr unbemerkt. */
    if (!$robots || $evgeprueft === 0 || $erreicht === 0) {
        $add('PRUEF.EREIGNISSE', 2, ro_t('PRUEF.NICHTS_GEMESSEN'));
    } elseif ($evlesbar > 0) {
        $add('PRUEF.EREIGNISSE', 1, sprintf(ro_t('PRUEF.EREIGNISSE_OK'), $evzahl,
            '/api/v2/' . (ro_ereignis_pfad(1) !== '' ? ro_ereignis_pfad(1) : 'events')));
    } else {
        $add('PRUEF.EREIGNISSE', 0, ro_t('PRUEF.EREIGNISSE_NEIN'));
    }

    list($sb_ok, $sb_satz) = schaubild_pruefzeile(require dirname(ro_oberflaeche_datei()) . '/schaubild_linie.php');
    $add('SCHAUBILD.PRUEFUNG', $sb_ok ? 1 : 0, $sb_satz);

    /* Passen Leiste, Bereiche und Positivliste zusammen? (siehe ro_reiterlage) */
    $rl = ro_reiterlage();
    if (!$rl['lesbar']) {
        $add('PRUEF.REITER', 2, ro_t('PRUEF.REITER_UNLESBAR'));
    } elseif ($rl['fehlend'] || $rl['ueberzaehlig']) {
        $add('PRUEF.REITER', 0, sprintf(ro_t('PRUEF.REITER_FEHLT'),
            implode(', ', array_merge($rl['fehlend'], $rl['ueberzaehlig']))));
    } else {
        $add('PRUEF.REITER', 1, sprintf(ro_t('PRUEF.REITER_OK'),
            count($rl['leiste']), count($rl['bereiche']), count($rl['liste'])));
    }

    /* U9 (Durchgang 01.10.2026): drei Pflichtzeilen aus Regeln/04. */
    $fl = ro_formularlage();
    if (!$fl['lesbar']) {
        $add('PRUEF.MERKMAL', 2, ro_t('PRUEF.REITER_UNLESBAR'));
        $add('PRUEF.ACTIVE', 2, ro_t('PRUEF.REITER_UNLESBAR'));
    } else {
        $add('PRUEF.MERKMAL', ($fl['formulare'] > 0 && $fl['formulare'] === $fl['mit_merkmal']) ? 1 : 0,
            sprintf(ro_t('PRUEF.MERKMAL_ZAHL'), $fl['mit_merkmal'], $fl['formulare']));
        $add('PRUEF.ACTIVE', $fl['ohne_active'] ? 0 : 1,
            $fl['ohne_active'] ? implode(', ', $fl['ohne_active']) : ro_t('PRUEF.ACTIVE_OK'));
    }
    if (trim((string) $cfg['aktionstoken']) === '') {
        $add('PRUEF.ENDPUNKT', 2, ro_t('PRUEF.ENDPUNKT_KEIN_TOKEN'));
    } elseif (!$test_offen) {
        $add('PRUEF.ENDPUNKT', 2, ro_t('PRUEF.ENDPUNKT_ZU'));
    } else {
        list($es, $et) = ro_endpunkt_probe((string) $cfg['aktionstoken']);
        $add('PRUEF.ENDPUNKT', $es, $et);
    }

    /* Nennt die Themenliste genau das, was der Sender bildet?
     *
     * Gemessen wird die WIRKUNG: ro_mqtt_werte() wird wirklich gebildet und
     * gegen ro_mqtt_themen() gehalten. Bis 1.1.3 lief die Tabelle ueber die
     * volle Feldliste und nannte zwei Themen, die nie hinausgingen. */
    $themen = array_keys(ro_mqtt_themen(null, 1));
    $wurzel_t = ro_mqtt_thema_saeubern($cfg['mqtt_topic']);
    $gesendet = array($wurzel_t . '/status/ok', $wurzel_t . '/status/ts',
                      $wurzel_t . '/status/zaehler');
    foreach (array_keys(ro_mqtt_werte(ro_state(1), 1)) as $k) {
        $gesendet[] = $wurzel_t . '/' . $k;
    }
    sort($themen); sort($gesendet);
    $nur_liste = array_values(array_diff($themen, $gesendet));
    $nur_sender = array_values(array_diff($gesendet, $themen));
    /* UND: rendert die Tabelle ueberhaupt noch aus dieser Liste?
     *
     * Ohne diese Frage misst die Zeile zu wenig. Aufgefallen bei der Eichung
     * durch Rueckbau: wird ro_mqtt_ausgenommen() geaendert, aendern sich Liste
     * UND Sender gleichermassen, und die Zeile bleibt gruen. Der Fehler, um den
     * es geht, war aber ein anderer - die Tabelle fuhr eine EIGENE Schleife
     * ueber ro_felder(). Genau das wird hier gemessen. */
    $ob = ro_oberflaeche_datei();
    $tabelle_aus_liste = ($ob !== '')
        && strpos((string) @file_get_contents($ob), 'ro_mqtt_themen(') !== false;
    if (!$tabelle_aus_liste) {
        $add('PRUEF.THEMEN', 0, ro_t('PRUEF.THEMEN_TABELLE'));
    } elseif ($nur_liste || $nur_sender) {
        $add('PRUEF.THEMEN', 0, sprintf(ro_t('PRUEF.THEMEN_AB'),
            implode(', ', array_merge($nur_liste, $nur_sender))));
    } else {
        $add('PRUEF.THEMEN', 1, sprintf(ro_t('PRUEF.THEMEN_OK'), count($themen)));
    }

    /* Nr. 36 b, Stufe 2 (1.1.15): EINE Zeile fuer die Sprachausgabe (ansage_pruefzeile()) - bis
     * 1.1.14 je eine fuer Alexa-NG und fuer Google. Ein anderes Plugin wird nur bei geoeffnetem
     * Reiter Test gefragt (selftest=1, spricht nicht), der Music Server nie. */
    list($as, $at) = ro_pruef_ansage($cfg, $test_offen);
    $add('PRUEF.ANSAGE', $as, $at);

    /* Gruppe 28 (1.1.23, E-E11): [MELDUNG] von Hand gepflegt - de/en gleich viele Schluessel, jeder bildbare da. */
    list($ms, $mt) = ro_meldung_pruefen();
    $add('PRUEF.MELDUNG', $ms, $mt);
    /* Gruppe 28 (1.1.23, N8): ohne openssl ist der Xiaomi-Treiber nicht nutzbar - nur genannt, wenn eine
     * Xiaomi-Zeile eingetragen ist. */
    $ro_miot = array();
    foreach ($robots as $ro_mn => $ro_mr) { if ($ro_mr['typ'] === 'miot') { $ro_miot[] = $ro_mn; } }
    if ($ro_miot) {
        $add('PRUEF.OPENSSL', extension_loaded('openssl') ? 1 : 0,
            extension_loaded('openssl') ? 'PHP ' . PHP_VERSION : ro_t('PRUEF.OPENSSL_FEHLT'));
    }
    // Gruppe 28 (1.1.23, E-E12): der HTTP-Lesezweig fuer Loxone (Reiter Einbindung).
    $add('PRUEF.LESEZWEIG', empty($cfg['endpunkt_ein']) ? 2 : 1,
        ro_t(empty($cfg['endpunkt_ein']) ? 'PRUEF.LESEZWEIG_AUS' : 'PRUEF.LESEZWEIG_EIN'));

    // Nicht-stoeren-Zeit in Valetudo - sie kann einem Loxone-Programm in die
    // Quere fahren, ohne dass jemand daran denkt.
    if ($ro_v1) {
        $dnd = ro_ruhezeit($ro_v1);
        if (is_array($dnd) && isset($dnd['enabled'])) {
            // 1.1.30 (SR-1): Valetudo liefert UTC, gezeigt wird Ortszeit.
            $ro_von = ro_ruhezeit_utc((int) $dnd['start']['hour'], (int) $dnd['start']['minute'], false);
            $ro_bis = ro_ruhezeit_utc((int) $dnd['end']['hour'], (int) $dnd['end']['minute'], false);
            $add('PRUEF.RUHEZEIT', empty($dnd['enabled']) ? 1 : 2,
                empty($dnd['enabled']) ? '' : sprintf('%02d:%02d-%02d:%02d',
                    $ro_von['hour'], $ro_von['minute'], $ro_bis['hour'], $ro_bis['minute']));
        } else {
            $add('PRUEF.RUHEZEIT', 2, '');
        }
    }

    /* Gruppe 2 (1.1.22): die Befehlsbruecke - laeuft sie, und ist sie richtig eingerichtet (dasselbe wie
     * "befehlsbruecke.php --pruefen")? Entwurf sv 3.3, Reiter Test. */
    list($bzs, $bzt) = ro_bruecke_zustand();
    $add('PRUEF.BRUECKE', $bzs, $bzt);
    list($bps, $bpt) = ro_bruecke_pruefen();
    $add('PRUEF.BRUECKE_EINRICHTUNG', $bps, $bpt);

    /* Gruppe 2 (1.1.22): Ist jeder Name der Namenstabelle ein Name, unter dem das Gateway wirklich einen Wert
     * schickt (Bauart B58 Abfuhrkalender)? Die Gegenseite wird HIER aus den gesendeten Themen gebildet - nicht ueber
     * ro_mqtt_gateway_name(), sonst traefe ein Fehler dort beide Seiten gleich und die Zeile bliebe gruen. */
    $nt_wurzel = ro_mqtt_thema_saeubern($cfg['mqtt_topic']);
    $nt_soll = array();
    $nt_lang = ro_mqtt_langform();
    foreach (array_keys(ro_mqtt_werte(ro_state(1), 1)) as $k) {
        if (!isset($nt_lang[$k])) { $nt_soll[] = strtr($nt_wurzel . '/' . $k, array('/' => '_', '%' => '_', ' ' => '_')); }
    }
    foreach (array('status/zaehler', 'status/ok', 'status/befehle') as $k) {
        $nt_soll[] = strtr($nt_wurzel . '/' . $k, array('/' => '_', '%' => '_', ' ' => '_'));
    }
    $nt_ist = array();
    foreach (ro_mqtt_namen(1) as $nt_z) { $nt_ist[] = $nt_z['name']; }
    sort($nt_soll); sort($nt_ist);
    $nt_ab = array_merge(array_diff($nt_ist, $nt_soll), array_diff($nt_soll, $nt_ist));
    $add('PRUEF.NAMEN', $nt_ab ? 0 : 1, $nt_ab ? sprintf(ro_t('PRUEF.NAMEN_AB'), implode(', ', $nt_ab))
                                               : sprintf(ro_t('PRUEF.NAMEN_OK'), count($nt_ist)));

    /* 1.1.31: "Anwesenheit empfangen: ..., zuletzt um ..." und je Roboter mit Automatik der Stand - nur aus den Ablagen
     * (haus_quellen.json, auto_<n>.json), keine Sitzung am Broker beim Seitenaufbau. */
    ro_auto_pruefzeilen($cfg, $add);
    /* 1.1.46: Lade-Beanstandungen (Regeln/05, Sicherungsmodul 1.3.0) - rot, solange ein gespeicherter Wert beim Laden
     * nicht so gilt, wie er gespeichert ist. */
    $ro_lb = ro_lade_b(false);
    $ro_la = ro_lade_beanstandungen($cfg, false);
    $add('SICHERUNG.K_LADE_FRAGE', $ro_la ? 0 : 1,
        $ro_la ? implode(' ', sicherung_lade_saetze($ro_lb, $ro_la)) : sicherung_t('K_LADE_KEINE', $ro_lb));

    /* Gemeinsames Uhrmodul (Frage 95): Systemuhr gegen die Xiaomi-Cloud (Hoechstalter 30 Tage, Entscheidung 106). */
    list($uhr_s, $uhr_t) = uhr_pruefzeile(array('ordner' => ro_paths()['datadir'], 'dienst' => 'Xiaomi', 't' => 'ro_t',
        'hoechstalter_s' => 2592000));
    $z[] = array('bez' => 'UHR.F_UHR', 'ok' => $uhr_s === 1 ? 1 : -1, 'text' => $uhr_t, 'uhr' => $uhr_s);

    return $z;
}

/* ==================================================================
 * Treiber "Xiaomi MIoT" (Gruppe 28, 1.1.23; Entscheidung 3, Entwurf 2.2-2.4, 3.3, 3.8, E-E1-E-E9)
 * ==================================================================
 *
 * Ein Xiaomi-Saugroboter OHNE Valetudo (Hausherr: Xiaomi T12, xiaomi.vacuum.c103, 3irobotix) spricht im Heimnetz das
 * miIO-Protokoll (UDP 54321). Je Roboterzeile waehlt das Feld "typ" den Treiber: 'valetudo' (fehlt -> Valetudo, jede
 * bestehende Zeile bleibt) oder 'miot'. Beide Treiber fuellen DIESELBEN Felder; Fertig-Erkennung, Meldungen,
 * Zwischenspeicher, MQTT und Befehlsbruecke sind gemeinsam (ro_state(), ro_command()).
 *
 * Protokoll - belegt am Quelltext python-miio (github.com/rytilahti/python-miio, miio/protocol.py und
 * miio/miioprotocol.py, nur gelesen 26.10.2026; nichts uebernommen, nichts installiert):
 *   Kopf 32 Byte, Big Endian: 0x2131 (2) | Laenge gesamt (2) | 0 (4) | Geraetekennung (4) | Stempel (4) | Pruefsumme (16).
 *   Pruefsumme = MD5(Kopf[0..15] . Token . Nutzlast); Nutzlast = AES-128-CBC/PKCS7 von JSON . "\0" mit
 *   Schluessel = MD5(Token), IV = MD5(Schluessel . Token). Gruss = 0x2131 0x0020 + 28 x 0xFF; die Antwort traegt
 *   Kennung und Stempel. Nur openssl_encrypt()/openssl_decrypt() und udp://-Stroeme - kein python-miio, kein pip,
 *   kein exec, kein Fremdprozess (Entscheidung 3).
 * Belegung JE MODELL (Nachbau 26.10. spaet nach dem Geraetetest: der T12 des Hausherrn meldet miIO.info
 * xiaomi.vacuum.b106bk, nicht c103) - Tabelle ro_miot_modelle(), Quelle je Modell die offizielle MIoT-Spezifikation
 * (home.miot-spec.com/spec/<modell>, Daten miot-spec.org/miot-spec-v2/instance?type=<urn>, nur gelesen 26.10.2026):
 *   c103   urn:miot-spec-v2:device:vacuum:0000A006:xiaomi-c103:2   - Saugstufe 2/11, Modus 0-3, Status 0-10
 *   b106bk urn:miot-spec-v2:device:vacuum:0000A006:xiaomi-b106bk:1 - Saugstufe 7/5 (2/11 gibt es nicht -> -4003,
 *          am Geraet gemessen), Modus 0-2, Status 0-8, Raum-IDs ueber map 10/2 + Aktion 10/13 (ungeprueft)
 * Ein unbekanntes Modell faehrt mit der c103-Tabelle (gemeinsame MIoT-Grundform siid 2/3) und bekommt im Reiter Test
 * eine Warnung. Das Modell kommt aus miIO.info (einmal am Tag je Roboter, tmp/miot_modell_N.json ohne Geheimnis).
 *
 * DER TOKEN geht nie in Protokoll, Antwortzeile, Reiter Test, Fehlermeldung, Kommandozeile oder Umgebung; die
 * Sitzung haelt ihn nur im Speicher dieses Prozesses (Regeln/05, Entscheidung 3). Auch die Geraetekennung wird
 * nirgends gezeigt (ein Geraetemerkmal wie die Seriennummer).
 */

/** Die Geraetetypen einer Roboterzeile - EINE Liste fuer Formular, Sicherung und Treiberwahl. */
function ro_robot_typen()
{
    return array('valetudo', 'miot');
}

/** Der feste miIO-Port. */
define('RO_MIIO_PORT', 54321);

/**
 * Nach so vielen Sekunden ohne frischen Geraetestempel gruesst die Sitzung vor dem naechsten Paket neu (Nachbau 26.10.
 * spaet). Beleg: python-miio (miio/miioprotocol.py, Zweig master, gelesen 26.10.2026) fuehrt dafuer handshake_timeout
 * ein ("Some devices require a recent handshake to accept commands") und rechnet den Stempel als letzter
 * Geraetestempel + 1 s. Am T12 gemessen: ein Paket mit einem 120 s zurueckliegenden Stempel bleibt ohne Antwort.
 */
define('RO_MIIO_GRUSS_ALTER', 10);

/** Token (32 Hex, Gross- oder Kleinbuchstaben) -> 16 Byte, sonst false. */
function ro_miio_token_bin($hex)
{
    $hex = strtolower(trim((string) $hex));
    if (!preg_match('/^[0-9a-f]{32}\z/', $hex)) { return false; }
    return hex2bin($hex);
}

/** array(Schluessel, IV) - je 16 Byte roh (python-miio: key = md5(token), iv = md5(key + token)). */
function ro_miio_schluessel($tok)
{
    $key = md5($tok, true);
    return array($key, md5($key . $tok, true));
}

function ro_miio_verschluesseln($klar, $tok)
{
    list($key, $iv) = ro_miio_schluessel($tok);
    // OPENSSL_RAW_DATA: Rohbytes; ohne OPENSSL_ZERO_PADDING rechnet openssl PKCS7 selbst.
    return openssl_encrypt($klar, 'aes-128-cbc', $key, OPENSSL_RAW_DATA, $iv);
}

function ro_miio_entschluesseln($geheim, $tok)
{
    list($key, $iv) = ro_miio_schluessel($tok);
    $k = openssl_decrypt($geheim, 'aes-128-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return $k === false ? false : rtrim($k, "\0");
}

/** Ein Paket bauen. $did = 4 Byte roh, $stempel = ganze Zahl. */
function ro_miio_paket($did, $stempel, $tok, $json)
{
    $nutz = ro_miio_verschluesseln($json . "\0", $tok);
    if ($nutz === false) { return false; }
    $kopf = pack('nnN', 0x2131, 32 + strlen($nutz), 0) . $did . pack('N', $stempel & 0xFFFFFFFF);
    return $kopf . md5($kopf . $tok . $nutz, true) . $nutz;
}

/**
 * Ein empfangenes Paket zerlegen: array('lage' => ok|gruss|kurz|magie|laenge|summe|entschl|json, 'did', 'stempel', 'j').
 * Was die Pruefsumme nicht besteht (falscher Token, fremdes Paket), wird nie entschluesselt.
 */
function ro_miio_zerlegen($roh, $tok)
{
    $aus = array('lage' => 'kurz', 'did' => '', 'stempel' => 0, 'j' => null);
    if (strlen($roh) < 32) { return $aus; }
    $k = unpack('nmagie/nlaenge/Nunbekannt', substr($roh, 0, 8));
    if ($k['magie'] !== 0x2131) { $aus['lage'] = 'magie'; return $aus; }
    if ($k['laenge'] !== strlen($roh)) { $aus['lage'] = 'laenge'; return $aus; }
    $aus['did'] = substr($roh, 8, 4);
    $s = unpack('Nst', substr($roh, 12, 4));
    $aus['stempel'] = $s['st'];
    if ($k['laenge'] === 32) { $aus['lage'] = 'gruss'; return $aus; }
    $nutz = substr($roh, 32);
    if (!hash_equals(md5(substr($roh, 0, 16) . $tok . $nutz, true), substr($roh, 16, 16))) {
        $aus['lage'] = 'summe';
        return $aus;
    }
    $klar = ro_miio_entschluesseln($nutz, $tok);
    if ($klar === false) { $aus['lage'] = 'entschl'; return $aus; }
    $j = json_decode($klar, true);
    if (!is_array($j)) {
        // python-miio kennt Geraete mit ",," im JSON - dieselbe Nachbesserung, nichts weiter.
        $j = json_decode(str_replace(',,', ',', $klar), true);
    }
    if (!is_array($j)) { $aus['lage'] = 'json'; return $aus; }
    $aus['lage'] = 'ok';
    $aus['j'] = $j;
    return $aus;
}

/** UDP-Strom zum Roboter - ohne die Erweiterung "sockets" (wie ro_udp_senden()). */
function ro_miio_strom($ip, $port)
{
    $s = @stream_socket_client('udp://' . $ip . ':' . (int) $port, $en, $es, 1);
    return $s === false ? null : $s;
}

/** Ein Datagramm lesen, hoechstens $tmo s. null = Zeitablauf oder niemand am Port (ICMP: fread liefert ''). */
function ro_miio_lesen($s, $tmo)
{
    $bis = microtime(true) + $tmo;
    while (true) {
        $rest = $bis - microtime(true);
        if ($rest <= 0) { return null; }
        $r = array($s); $w = null; $e = null;
        $n = @stream_select($r, $w, $e, (int) floor($rest), (int) (($rest - floor($rest)) * 1000000));
        if ($n === false) { return null; }
        if ($n === 0) { continue; }
        $d = @fread($s, 4096);
        if ($d !== false && $d !== '') { return $d; }
        return null;
    }
}

/** Gruss: array(ok, Kennung (4 Byte), Stempel, ms). Zwei Versuche je 1 s - ein verlorenes Datagramm ist kein Ausfall. */
function ro_miio_gruss($s, $tmo = 1.0, $versuche = 2)
{
    $gruss = pack('nn', 0x2131, 0x0020) . str_repeat("\xff", 28);
    for ($i = 0; $i < $versuche; $i++) {
        $t0 = microtime(true);
        @fwrite($s, $gruss);
        $d = ro_miio_lesen($s, $tmo);
        if ($d === null) { continue; }
        if (strlen($d) === 32 && substr($d, 0, 2) === "\x21\x31") {
            $st = unpack('Nst', substr($d, 12, 4));
            return array(true, substr($d, 8, 4), $st['st'], (int) round((microtime(true) - $t0) * 1000));
        }
    }
    return array(false, '', 0, 0);
}

/**
 * Eine Sitzung = ein Gruss je Lauf bzw. je Befehl (E-E4; kein Merker ueber Prozesse, keine Datei). Rueckgabe
 * array('fehler' => ''|TOKEN_FORM|OPENSSL|NETZ|KEIN_GRUSS, 's', 'tok', 'did', 'stempel', 'stempel_zeit', 'id', 'gruss_ms').
 * $r ist die Roboterzeile (ip, token; 'miio_port' nur fuer die Proben gegen die Attrappe).
 */
function ro_miio_sitzung($r)
{
    if (!extension_loaded('openssl')) { return array('fehler' => 'OPENSSL'); }
    $tok = ro_miio_token_bin(isset($r['token']) ? $r['token'] : '');
    if ($tok === false) { return array('fehler' => 'TOKEN_FORM'); }
    $s = ro_miio_strom($r['ip'], isset($r['miio_port']) ? (int) $r['miio_port'] : RO_MIIO_PORT);
    if ($s === null) { return array('fehler' => 'NETZ'); }
    list($ok, $did, $stempel, $ms) = ro_miio_gruss($s);
    if (!$ok) { @fclose($s); return array('fehler' => 'KEIN_GRUSS'); }
    return array('fehler' => '', 's' => $s, 'tok' => $tok, 'did' => $did,
                 'stempel' => $stempel, 'stempel_zeit' => microtime(true),
                 // Laufnummer: zufaelliger Beginn, damit zwei Prozesse kurz nacheinander nicht dieselbe senden.
                 'id' => mt_rand(1, 8999), 'gruss_ms' => $ms);
}

/** Sitzung schliessen und den Token aus dem Speicher nehmen. */
function ro_miio_schliessen(array &$z)
{
    if (isset($z['s']) && is_resource($z['s'])) { @fclose($z['s']); }
    $z['tok'] = '';
    $z['s'] = null;
}

/** Stempel fuer das naechste Paket: letzter Geraetestempel + verstrichene ganze Sekunden + 1 (python-miio: +1 s). */
function ro_miio_stempel(array $z)
{
    return (int) $z['stempel'] + (int) floor(microtime(true) - $z['stempel_zeit']) + 1;
}

/**
 * Ein Aufruf mit Wiederholung. Rueckgabe array(lage, result|null, fehlercode, text);
 * lage: ok | fehler (error vom Geraet) | keine_antwort | token (Antwort kam, Summe/Entschluesseln falsch).
 * Frist 2 s je Paket, hoechstens 2 Pakete: nach Zeitablauf neue Laufnummer (+100 wie python-miio) und ein Neugruss,
 * bei error.code -9999/-30001 gleich die naechste Nummer. Schlimmster Fall 2 x 1 s + 2 x 2 s + 1 s = 7 s.
 * Liegt der letzte Geraetestempel laenger als RO_MIIO_GRUSS_ALTER s zurueck (lange Pause in einer Sitzung), kommt
 * VOR dem Paket ein Neugruss (ein Versuch, 1 s) - der Stempel beruht dann auf dem frischen Geraetestempel.
 */
function ro_miio_rufen(array &$z, $methode, $params, $tmo = 2.0, $versuche = 2)
{
    $letzte = 'keine_antwort';
    for ($i = 0; $i < $versuche; $i++) {
        if (microtime(true) - (float) $z['stempel_zeit'] > RO_MIIO_GRUSS_ALTER) {
            list($ok, $did, $st) = ro_miio_gruss($z['s'], 1.0, 1);
            if ($ok) { $z['did'] = $did; $z['stempel'] = $st; $z['stempel_zeit'] = microtime(true); }
        }
        $id = $z['id'];
        $json = json_encode(array('id' => $id, 'method' => $methode, 'params' => $params),
                            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $p = ($json === false) ? false : ro_miio_paket($z['did'], ro_miio_stempel($z), $z['tok'], $json);
        if ($p === false) { return array('fehler', null, 0, 'OPENSSL'); }
        @fwrite($z['s'], $p);
        $bis = microtime(true) + $tmo;
        $antwort = null;
        while (($rest = $bis - microtime(true)) > 0) {
            $d = ro_miio_lesen($z['s'], $rest);
            if ($d === null) { break; }
            $t = ro_miio_zerlegen($d, $z['tok']);
            if ($t['lage'] === 'gruss') { continue; }                      // verspaeteter Gruss
            if ($t['lage'] !== 'ok') { $letzte = 'token'; continue; }      // Summe/Entschluesseln falsch
            $z['stempel'] = $t['stempel'];
            $z['stempel_zeit'] = microtime(true);
            if (!isset($t['j']['id']) || (int) $t['j']['id'] !== $id) { continue; }   // alte Antwort
            $antwort = $t['j'];
            break;
        }
        if ($antwort === null) {
            $z['id'] = ($z['id'] + 100) % 9999 + 1;
            list($ok, $did, $st) = ro_miio_gruss($z['s'], 1.0, 1);
            if ($ok) { $z['did'] = $did; $z['stempel'] = $st; $z['stempel_zeit'] = microtime(true); }
            continue;
        }
        $z['id'] = $z['id'] % 9999 + 1;
        if (isset($antwort['error'])) {
            $c = isset($antwort['error']['code']) ? (int) $antwort['error']['code'] : 0;
            if (in_array($c, array(-9999, -30001), true) && $i + 1 < $versuche) { $letzte = 'fehler'; continue; }
            return array('fehler', null, $c, '');
        }
        return array('ok', isset($antwort['result']) ? $antwort['result'] : null, 0, '');
    }
    return array($letzte, null, 0, '');
}

/**
 * Die Treiber-Tabelle JE MODELL (Nachbau 26.10. spaet). Quelle: offizielle MIoT-Spezifikation je urn (siehe Kopf).
 *   lesen        Name => (siid, piid) fuer EIN get_properties je Minute (fuenf Werte)
 *   status       MIoT-Status -> Statuszahl des Plugins (fehlt -> 8 "unbekannt"); laedt: Stati mit Ladestrom
 *   modus/saug   MIoT-Wert -> Plugin-Code (E-E5); modus_setzen/fan_setzen: (siid, piid, Befehlswert => MIoT-Wert)
 *   start/stop/home (siid, aiid); raum (siid, aiid, piid des Eingangs Raum-IDs)
 *   raeume       wie der Reiter Test die Raum-IDs liest: ('eigenschaft', siid, piid) oder
 *                ('aktion', siid, aiid, siid_karte, piid_karte, piid_ausgabe) - die Karten-Nummer kommt aus get_properties
 *   hinweis      fault-Werte, die KEIN Fehler sind (fehler bleibt 0, Code nicht 9; roh im Reiter Test)
 *   gemessen     was am Geraet gemessen ist (sonst "nein")
 */
function ro_miot_modelle()
{
    $c103 = array(
        'urn' => 'urn:miot-spec-v2:device:vacuum:0000A006:xiaomi-c103:2',
        'lesen' => array('status' => array(2, 1), 'fehler' => array(2, 2), 'modus' => array(2, 4), 'saug' => array(2, 11),
                         'akku' => array(3, 1)),
        // 0 Sleep, 1 Idle, 2 Paused, 3 Go Charging, 4 Charging, 5 Sweeping, 6 Sweeping and Mopping, 7 Mopping,
        // 8 Upgrading, 9 BuildingMap, 10 Charged
        'status' => array(0 => 1, 1 => 1, 2 => 3, 3 => 4, 4 => 0, 5 => 2, 6 => 2, 7 => 2, 8 => 8, 9 => 5, 10 => 0),
        'laedt' => array(4),
        'modus' => array(0 => 1, 1 => 3, 2 => 2, 3 => 4),        // Sweep, Sweep And Mop, Mop, Sweep Then Mop
        'saug' => array(0 => 2, 1 => 3, 2 => 4, 3 => 5),         // Silent, Basic, Strong, Full Speed
        'modus_setzen' => array(2, 4, array('vacuum' => 0, 'vacuum_and_mop' => 1, 'mop' => 2, 'vacuum_then_mop' => 3)),
        'fan_setzen' => array(2, 11, array('low' => 0, 'medium' => 1, 'high' => 2, 'max' => 3)),
        'start' => array(2, 1), 'stop' => array(2, 2), 'home' => array(3, 1), 'raum' => array(2, 7, 10),
        'raeume' => array('eigenschaft', 2, 10),
        'hinweis' => array(),
        'statusname' => array(),
        'zusatz' => array(),      // Nachbau 27.10.: keine gemessene Belegung -> Verbrauch/Reinigung/Wasser -1
        'wasser' => array(),
        'gemessen' => 'nein',
    );
    $b106bk = array(
        'urn' => 'urn:miot-spec-v2:device:vacuum:0000A006:xiaomi-b106bk:1',
        'lesen' => array('status' => array(2, 1), 'fehler' => array(2, 2), 'modus' => array(2, 4), 'saug' => array(7, 5),
                         'akku' => array(3, 1)),
        // 0 Sleep, 1 Idle, 2 Paused, 3 Go Charging, 4 Charging, 5 Sweeping, 6 Mopping, 7 Sweeping and Mopping, 8 Upgrade
        'status' => array(0 => 1, 1 => 1, 2 => 3, 3 => 4, 4 => 0, 5 => 2, 6 => 2, 7 => 2, 8 => 8),
        'laedt' => array(4),
        'modus' => array(0 => 1, 1 => 3, 2 => 2),                // Sweep, SweepAndMop, Mop (kein "erst saugen, dann wischen")
        'saug' => array(0 => 2, 1 => 3, 2 => 4, 3 => 5),         // 7/5 suction-state: Slient, Standard, Medium, Turbo
        'modus_setzen' => array(2, 4, array('vacuum' => 0, 'vacuum_and_mop' => 1, 'mop' => 2)),
        'fan_setzen' => array(7, 5, array('low' => 0, 'medium' => 1, 'high' => 2, 'max' => 3)),
        'start' => array(2, 1), 'stop' => array(2, 2), 'home' => array(3, 1), 'raum' => array(2, 7, 10),
        // 2/10 room-ids ist laut Spezifikation nicht lesbar (access leer); die Raumliste liefert die Aktion 10/13
        // get-map-room-list (Eingang 2 cur-map-id, Ausgabe 17 room-id-name-list) - ungeprueft bis zum Geraetetest.
        'raeume' => array('aktion', 10, 13, 10, 2, 17),
        // fault 2/2 ist laut Spezifikation nur ein Wertebereich 0-3000 ohne Liste. Gemessen (26./27.10.2026): 2105 bei
        // Status 4 in der Station (Akku 100), 2108 bei Status 6 beim Reinigen (Fahrprobe, Modus 1 SweepAndMop) - beide
        // ohne Stoerung. Dritter Nachbau (Nachtrag 27.10. nachts): der ganze Bereich 2100-2199 ist ein Hinweis (fehler 0,
        // Code nicht 9, roh im Reiter Test); jeder andere Wert bleibt ein Fehler ("MIoT-Fehler n").
        'hinweis' => range(2100, 2199),
        'statusname' => array(6 => 'MIOT_STATUS_7', 7 => 'MIOT_STATUS_6'),
        /* Nachbau 27.10.: die Zusatzwerte (am Geraet gelesen, Gerätetest 3b) - EIN zweites get_properties je Minute,
         * ein Versuch (ro_miot_zusatz_abbilden()). */
        'zusatz' => array('seite_pct' => array(7, 8), 'seite_h' => array(7, 9), 'haupt_pct' => array(7, 10),
                          'haupt_h' => array(7, 11), 'filter_pct' => array(7, 12), 'filter_h' => array(7, 13),
                          'mop_pct' => array(7, 14), 'mop_h' => array(7, 15), 'dauer' => array(7, 22),
                          'flaeche' => array(7, 23), 'wasser' => array(7, 6)),
        'wasser' => array(0 => 2, 1 => 3, 2 => 4),                // 7/6 water-state: Low, Mid, High
        /* 1.1.33: Wischwasser setzen ueber 7/6 (Spezifikation: read, notify, write; 0 Low, 1 Mid, 2 High). Am T12 des
         * Hausherrn gemessen 07.11.2026 in der Station (Status 4): 1 gelesen, 2 geschrieben (MIOT 0) und 2 gelesen,
         * 1 zurueckgeschrieben und 1 gelesen. Nur die drei Stufen des Geraets; off/min/max -> NICHT_UNTERSTUETZT. */
        'wasser_setzen' => array(7, 6, array('low' => 0, 'medium' => 1, 'high' => 2)),
        'gemessen' => '26.10.2026 lesend: Gruss 18 ms, status 4, fault 2105, 2/11 -4003, Akku 100, Firmware 4.3.3_0010;'
                    . ' 27.10.2026: Belegung greift, Verbrauchsmaterial/Dauer/Flaeche/Wasser lesbar;'
                    . ' 27.10.2026 nachts Fahrprobe: home/start/stop MIOT 0, Reinigen status 6 fault 2108, Station 4/2105',
    );
    return array('xiaomi.vacuum.c103' => $c103, 'xiaomi.vacuum.b106bk' => $b106bk);
}

/** Ist die Belegung dieses Modells bekannt (Tabelle)? Nur unbekannte Modelle bekommen die Warnung. */
function ro_miot_modell_bekannt($modell)
{
    return is_string($modell) && $modell !== '' && array_key_exists($modell, ro_miot_modelle());
}

/** Die Tabelle eines Modells; unbekannt oder leer -> c103 (MIoT-Grundform siid 2/3) mit 'bekannt' => false. */
function ro_miot_tabelle($modell = '')
{
    $alle = ro_miot_modelle();
    $bekannt = ro_miot_modell_bekannt($modell);
    $t = $bekannt ? $alle[$modell] : $alle['xiaomi.vacuum.c103'];
    $t['modell'] = $bekannt ? $modell : '';
    $t['bekannt'] = $bekannt;
    return $t;
}

/** Die fuenf Eigenschaften des Minutenlaufs fuer ein Modell (ohne Angabe: Grundform). */
function ro_miot_belegung($tab = null)
{
    if (!is_array($tab)) { $tab = ro_miot_tabelle(''); }
    return $tab['lesen'];
}

/**
 * Das Modell des Roboters dieser Sitzung: aus tmp/miot_modell_N.json (24 h, gleiche Adresse), sonst EIN miIO.info
 * in der offenen Sitzung. Rueckgabe Modellname oder '' (keine Antwort / unbrauchbar - dann gilt die Grundform).
 * Die Antwort von miIO.info kann den Token tragen - sie wird sofort verworfen, gespeichert wird nur das Modell.
 */
function ro_miot_modell_holen(array &$z, $dev, $ip)
{
    $dev = max(1, (int) $dev);
    $f = ro_tmpdir() . '/miot_modell_' . $dev . '.json';
    if (is_file($f) && time() - (int) @filemtime($f) < 86400) {
        $c = json_decode((string) @file_get_contents($f), true);
        if (is_array($c) && isset($c['modell'], $c['adresse']) && $c['adresse'] === (string) $ip && is_string($c['modell'])) {
            return $c['modell'];
        }
    }
    list($l, $info) = ro_miio_rufen($z, 'miIO.info', array());
    $m = ($l === 'ok' && is_array($info) && isset($info['model']) && is_string($info['model'])
          && preg_match('/^[a-z0-9_.\-]{3,60}\z/', $info['model'])) ? $info['model'] : '';
    $fw = ($l === 'ok' && is_array($info) && isset($info['fw_ver']) && is_scalar($info['fw_ver']))
        ? substr((string) $info['fw_ver'], 0, 30) : '';
    unset($info);
    $z['info_lage'] = $l;   // Nachbau 27.10.: ohne Antwort beendet ro_miot_state() den Abruf
    if ($m !== '') { ro_write_json($f, array('modell' => $m, 'firmware' => $fw, 'adresse' => (string) $ip)); }
    return $m;
}

/**
 * EIN get_properties fuer eine Liste Name => (siid, piid). Rueckgabe array(lage, Name => array(Wert|null, Code), Code).
 * Jede Eigenschaft traegt im Feld did ihren Namen; das Geraet gibt ihn zurueck - die Zuordnung braucht keine
 * Reihenfolge. Ein Eintrag mit code != 0 bleibt null (-> -1), nie 0.
 */
function ro_miot_lesen(array &$z, array $liste, $versuche = 2)
{
    $params = array();
    foreach ($liste as $name => $sp) {
        $params[] = array('did' => $name, 'siid' => $sp[0], 'piid' => $sp[1]);
    }
    list($lage, $res, $code) = ro_miio_rufen($z, 'get_properties', $params, 2.0, $versuche);
    $werte = array();
    foreach ($liste as $name => $sp) { $werte[$name] = array(null, null); }
    if ($lage !== 'ok' || !is_array($res)) { return array($lage, $werte, $code); }
    foreach ($res as $e) {
        if (!is_array($e) || !isset($e['did']) || !array_key_exists((string) $e['did'], $werte)) { continue; }
        $c = isset($e['code']) ? (int) $e['code'] : -1;
        $werte[(string) $e['did']] = array($c === 0 && array_key_exists('value', $e) ? $e['value'] : null, $c);
    }
    return array('ok', $werte, 0);
}

/**
 * Zustand des Xiaomi-Roboters in die Felder des Zustands (Entwurf 2.3, E-E5) - nach der Tabelle des Modells.
 * $st kommt mit den -1-Vorgaben aus ro_state(). Statuszahl laut Tabelle 'status' (unbekannt -> 8), fault != 0 -> 9,
 * ausser der Wert steht in 'hinweis' (dann fehler 0); roh bleiben miot_status und miot_fehler fuer den Reiter Test.
 * Dritter Nachbau: beim Reinigen (Code 2 wie Valetudo "cleaning") steht in 'taetigkeit' der Statusname nach der
 * Tabelle (b106bk 5 saugt, 6 wischt, 7 saugt und wischt) - ro_state() haengt ihn an den Statustext; sonst ''.
 */
function ro_miot_abbilden(array $st, array $w, $tab = null, $dev = 1)
{
    if (!is_array($tab)) { $tab = ro_miot_tabelle(''); }
    $wert = function ($n) use ($w) { return isset($w[$n]) ? $w[$n][0] : null; };
    $status = $wert('status');
    if ($status === null || !is_numeric($status)) { return $st; }          // ohne Status kein Zustand: ok bleibt 0
    $st['ok'] = 1;
    $s = (int) $status;
    $st['code'] = isset($tab['status'][$s]) ? $tab['status'][$s] : 8;
    $st['miot_status'] = $s;
    $st['laedt'] = in_array($s, $tab['laedt'], true) ? 1 : 0;             // kein eigener Ladestatus (Entscheidung 3)
    $f = $wert('fehler');
    if ($f !== null && is_numeric($f)) {
        $st['miot_fehler'] = (int) $f;
        /* 1.1.38: bis 1.1.37 bog max(0, ...) einen negativen Fehlerwert still auf 0, eine Obergrenze gab es nicht.
         * Jetzt im Feldbereich (FEHLER 0 bis 100000), sonst -1 und eine Protokollzeile je Wechsel. Der Fehlerzustand
         * (Code 9) haengt wie bisher daran, dass der Roboter einen Wert ueber 0 meldet. */
        if (in_array((int) $f, $tab['hinweis'], true)) {
            $st['fehler'] = 0;
        } else {
            ro_feld_messwert($st, $dev, 'fehler', $f, (int) $f, 'fault');
        }
        if ((int) $f > 0 && !in_array((int) $f, $tab['hinweis'], true)) { $st['code'] = 9; }
    }
    $st['taetigkeit'] = $st['code'] === 2
        ? (isset($tab['statusname'][$s]) ? $tab['statusname'][$s] : 'MIOT_STATUS_' . max(0, min(10, $s))) : '';
    $a = $wert('akku');
    // 1.1.38: ausserhalb des Feldbereichs wie bisher -1, dazu jetzt eine Protokollzeile je Wechsel.
    if ($a !== null) {
        // Geprueft wird der Wert des Geraets (wie bis 1.1.37), hinaus geht er ganzzahlig.
        $st['batterie'] = (int) ro_feld_messwert($st, $dev, 'batterie', $a, is_numeric($a) ? $a + 0 : null, 'battery-level');
    } else {
        $st['batterie'] = -1;
    }
    $m = $wert('modus');
    $st['modus'] = ($m !== null && is_numeric($m) && isset($tab['modus'][(int) $m])) ? $tab['modus'][(int) $m] : -1;
    $g = $wert('saug');
    $st['saugstufe'] = ($g !== null && is_numeric($g) && isset($tab['saug'][(int) $g])) ? $tab['saug'][(int) $g] : -1;
    return $st;
}

/**
 * Was ein Xiaomi-Roboter kann - EINE Liste fuer ro_command(), die Spalte "Xiaomi T12" im Reiter Einbindung, den Reiter
 * Test und die Wiki (E-E7). 'pruef': 'ja' oder 'ungeprueft' (segments bis zum Geraetetest, E-E8). Die Werte von fan
 * und modus kommen aus der Tabelle des Modells (b106bk kennt kein vacuum_then_mop -> NICHT_UNTERSTUETZT). Alle
 * uebrigen Befehle aus ro_befehle() quittiert das Plugin mit NICHT_UNTERSTUETZT.
 */
function ro_miot_befehle()
{
    return array(
        'start'    => array('pruef' => 'ja'),
        'stop'     => array('pruef' => 'ja'),
        'home'     => array('pruef' => 'ja'),
        'fan'      => array('pruef' => 'ja', 'werte' => array('low' => 0, 'medium' => 1, 'high' => 2, 'max' => 3)),
        'modus'    => array('pruef' => 'ja', 'werte' => array('vacuum' => 0, 'vacuum_and_mop' => 1, 'mop' => 2,
                                                              'vacuum_then_mop' => 3)),
        'segments' => array('pruef' => 'ungeprueft'),
        // 1.1.33: nur Modelle mit 'wasser_setzen' in der Tabelle (T12, gemessen 07.11.2026); sonst NICHT_UNTERSTUETZT.
        'wasser'   => array('pruef' => 'ja', 'werte' => array('low' => 0, 'medium' => 1, 'high' => 2)),
    );
}

/**
 * Ein Befehl an den Roboter in einer offenen Sitzung, nach der Tabelle des Modells. Rueckgabe array(ok 0/1, Info) -
 * Info ohne Token und ohne Antwort: MIOT <code> | MIIO <code> | TOKEN | KEINE_ANTWORT | NICHT_UNTERSTUETZT | PARAMETER.
 */
function ro_miot_befehl(array &$z, $cmd, $param = '', $tab = null)
{
    if (!is_array($tab)) { $tab = ro_miot_tabelle(''); }
    $b = ro_miot_befehle();
    if (!isset($b[$cmd])) { return array(0, 'NICHT_UNTERSTUETZT'); }
    switch ($cmd) {
        case 'start':
        case 'stop':
        case 'home':
            $r = ro_miio_rufen($z, 'action', array('did' => $cmd, 'siid' => $tab[$cmd][0], 'aiid' => $tab[$cmd][1], 'in' => array()));
            break;
        case 'fan':
        case 'modus':
            $s = $tab[$cmd === 'fan' ? 'fan_setzen' : 'modus_setzen'];
            if (!isset($s[2][$param])) { return array(0, 'NICHT_UNTERSTUETZT'); }
            $r = ro_miio_rufen($z, 'set_properties', array(array('did' => $cmd === 'fan' ? 'saug' : 'modus', 'siid' => $s[0],
                'piid' => $s[1], 'value' => $s[2][$param])));
            break;
        case 'wasser':     // 1.1.33
            if (!isset($tab['wasser_setzen'][2][$param])) { return array(0, 'NICHT_UNTERSTUETZT'); }
            $s = $tab['wasser_setzen'];
            $r = ro_miio_rufen($z, 'set_properties', array(array('did' => 'wasser', 'siid' => $s[0], 'piid' => $s[1],
                'value' => $s[2][$param])));
            break;
        case 'segments':
            // Raum-IDs, bis 16 je hoechstens 4 Ziffern; "x2" (Durchgaenge) kann der Roboter nicht. Wertform am Geraet messen.
            if (!preg_match('/^\d{1,4}(,\d{1,4}){0,15}\z/', (string) $param)) { return array(0, 'PARAMETER'); }
            $r = ro_miio_rufen($z, 'action', array('did' => 'raum', 'siid' => $tab['raum'][0], 'aiid' => $tab['raum'][1],
                'in' => array(array('piid' => $tab['raum'][2], 'value' => (string) $param))));
            break;
        default:
            return array(0, 'NICHT_UNTERSTUETZT');
    }
    list($lage, $res, $code) = $r;
    if ($lage !== 'ok') {
        return array(0, $lage === 'fehler' ? 'MIIO ' . $code : ($lage === 'token' ? 'TOKEN' : 'KEINE_ANTWORT'));
    }
    // action: {"code":0,"out":[]}; set_properties: [{"did":..,"code":0}]. 0 und 1 ("angenommen, laeuft") gelten als OK.
    $c = (is_array($res) && isset($res['code'])) ? (int) $res['code']
       : ((is_array($res) && isset($res[0]['code'])) ? (int) $res[0]['code'] : -1);
    return array(($c === 0 || $c === 1) ? 1 : 0, 'MIOT ' . $c);
}

/**
 * Der Geraeteteil von ro_state() fuer eine MIoT-Zeile: EIN Gruss, das Modell (Zwischenspeicher, sonst miIO.info) und
 * EIN get_properties (fuenf Werte laut Tabelle). Was der Roboter nicht meldet, bleibt -1 - und geht hinaus
 * (teil_ok = 1, N3): "nicht unterstuetzt" ist eine Aussage. Ereignisse gibt es beim T12 nicht (evlesbar 0). Ausfall:
 * $st['grund'] (OPENSSL | TOKEN_FORM | NETZ | KEIN_GRUSS | TOKEN | KEINE_ANTWORT | MIIO), ok bleibt 0 - den Rest
 * macht der gemeinsame Schluss in ro_state().
 */
function ro_miot_state($dev, array $r, array $st, $vorher = null)
{
    $st['teil_ok'] = array('statistik' => 1, 'gesamt' => 1, 'verbrauch' => 1);
    $st['evlesbar'] = 0;
    if (trim((string) $r['token']) === '') { $st['grund'] = 'TOKEN_FEHLT'; return $st; }
    if (ro_stumm($dev)) { $st['grund'] = 'KEIN_GRUSS'; return $st; }
    $z = ro_miio_sitzung($r);
    if ($z['fehler'] !== '') {
        if ($z['fehler'] === 'KEIN_GRUSS' || $z['fehler'] === 'NETZ') { ro_stumm_setzen($dev); }
        $st['grund'] = $z['fehler'];
        return $st;
    }
    ro_stumm_loeschen($dev);
    $tab = ro_miot_tabelle(ro_miot_modell_holen($z, $dev, $r['ip']));
    /* Nachbau 27.10. (Minutenbudget): blieb miIO.info ohne Antwort (6 s), antwortet auch get_properties nicht -
     * Ende statt weiterer 6 s. Ein Fehler des Geraets (error) laesst die Grundform gelten wie bisher. */
    if (isset($z['info_lage']) && in_array($z['info_lage'], array('keine_antwort', 'token'), true)) {
        ro_miio_schliessen($z);
        $st['grund'] = $z['info_lage'] === 'token' ? 'TOKEN' : 'KEINE_ANTWORT';
        return $st;
    }
    list($lage, $w, $code) = ro_miot_lesen($z, ro_miot_belegung($tab));
    /* Nachbau 27.10.: die Zusatzwerte des Modells (b106bk) - nur nach einer Antwort auf die fuenf Werte, EIN
     * Versuch (hoechstens 3 s). Ohne Antwort: Teilausfall wie beim Valetudo-Treiber (unten). */
    $lz = '';
    $wz = array();
    if ($lage === 'ok' && !empty($tab['zusatz'])) {
        list($lz, $wz) = ro_miot_lesen($z, $tab['zusatz'], 1);
    }
    ro_miio_schliessen($z);
    if ($lage !== 'ok') {
        $st['grund'] = $lage === 'token' ? 'TOKEN' : ($lage === 'fehler' ? 'MIIO ' . (int) $code : 'KEINE_ANTWORT');
        return $st;
    }
    $st = ro_miot_abbilden($st, $w, $tab, $dev);
    if ((int) $st['ok'] !== 1) { $st['grund'] = 'KEINE_ANTWORT'; return $st; }
    if (!empty($tab['zusatz'])) {
        if ($lz === 'ok') {
            $st = ro_miot_zusatz_abbilden($st, $wz, $tab, $dev);
            $warn_h = max(0, (int) ro_config()['warn_hours']);
            foreach (array('buerste_haupt', 'buerste_seite', 'filter', 'mop') as $k) {
                if ($st[$k] >= 0 && $st[$k] <= $warn_h) { $st['material_warn'] = 1; }
            }
        } else {
            // Teilausfall: Verbrauch und letzte Reinigung aus der letzten Messung, ueber MQTT nichts (teil_ok 0).
            $st['teil_ok']['statistik'] = 0;
            $st['teil_ok']['verbrauch'] = 0;
            foreach (array('statistik', 'verbrauch') as $g) { $st = ro_teil_uebernehmen($st, $vorher, $g); }
            foreach (ro_miot_zusatz_felder() as $k) {
                if (is_array($vorher) && array_key_exists($k, $vorher)) { $st[$k] = $vorher[$k]; }
            }
            if (is_array($vorher) && isset($vorher['material_warn'])) { $st['material_warn'] = (int) $vorher['material_warn']; }
        }
    }
    $st['fehlertext'] = $st['fehler'] > 0 ? sprintf(ro_t('MELDUNG.FEHLER_MIOT'), (int) $st['fehler']) : '';
    return $st;
}

/**
 * Ein Befehl an eine MIoT-Zeile (aus ro_command()). Rueckgabe array(ok, Info) wie ro_command().
 */
function ro_miot_command($cmd, array $r, $param)
{
    $b = ro_miot_befehle();
    if (!isset($b[$cmd])) { return array(0, 'NICHT_UNTERSTUETZT'); }
    if (trim((string) $r['token']) === '') { return array(0, 'TOKEN_FEHLT'); }
    $z = ro_miio_sitzung($r);
    if ($z['fehler'] !== '') { return array(0, $z['fehler']); }
    $tab = ro_miot_tabelle(ro_miot_modell_holen($z, isset($r['nr']) ? (int) $r['nr'] : 1, $r['ip']));
    $erg = ro_miot_befehl($z, $cmd, $param, $tab);
    ro_miio_schliessen($z);
    return $erg;
}

/**
 * Reiter Test fuer eine MIoT-Zeile (E-E9) - NUR bei offenem Reiter Test (Regeln/04 :396-397), ohne Bewegung:
 * (1) Gruss mit Laufzeit, (2) Token passt (status + Akku), (3) Raum-IDs roh nach der Tabelle des Modells (b106bk:
 * Karten-Nummer 10/2 und Aktion 10/13 get-map-room-list - eine Abfrage, keine Bewegung), dazu miIO.info (Modell,
 * Firmware - keine MAC, keine Kennung, kein Token; ein Token in der Antwort wird verworfen) und die fuenf Werte roh
 * (fault roh, auch ein Hinweiswert). Zwischenspeicher 60 s (miot_diag_N.json, ohne Geheimnis). Der Steckbrief geht
 * nach info_N.json (PRUEF.MODELL), das Modell nach miot_modell_N.json.
 * Rueckgabe array('gruss' => array(Stand, ms), 'token' => array(Stand, Grund, Status, Akku), 'raeume' => Rohtext|null,
 * 'modell', 'firmware', 'bekannt' (Tabelle vorhanden), 'roh' (Name=Wert/Code), 'zeit').
 */
function ro_miot_diagnose($dev, $force = false)
{
    $dev = max(1, (int) $dev);
    $cache = ro_tmpdir() . '/miot_diag_' . $dev . '.json';
    if (!$force && is_file($cache) && time() - filemtime($cache) < 60) {
        $c = json_decode((string) @file_get_contents($cache), true);
        if (is_array($c) && isset($c['gruss'], $c['bekannt'])) { return $c; }
    }
    $r = ro_robot($dev);
    $aus = array('gruss' => array(0, 0), 'token' => array(0, '', -1, -1), 'raeume' => null,
                 'modell' => '', 'firmware' => '', 'bekannt' => false, 'roh' => '', 'zeit' => time());
    if ($r === null || $r['typ'] !== 'miot') { return $aus; }
    if (!extension_loaded('openssl')) { $aus['token'] = array(0, 'OPENSSL', -1, -1); return $aus; }
    if (trim((string) $r['token']) === '') {
        $aus['token'] = array(0, 'TOKEN_FEHLT', -1, -1);
        $r['token'] = str_repeat('0', 32);       // nur fuer den Gruss: er braucht keinen Token
    }
    $z = ro_miio_sitzung($r);
    if ($z['fehler'] !== '') {
        if ($aus['token'][1] === '') { $aus['token'] = array(0, $z['fehler'], -1, -1); }
        ro_write_json($cache, $aus);
        return $aus;
    }
    $aus['gruss'] = array(1, (int) $z['gruss_ms']);
    if ($aus['token'][1] === 'TOKEN_FEHLT') {
        ro_miio_schliessen($z);
        ro_write_json($cache, $aus);
        return $aus;
    }
    list($lage, $w, $code) = ro_miot_lesen($z, array('status' => array(2, 1), 'akku' => array(3, 1)));
    if ($lage === 'ok' && $w['status'][0] !== null) {
        $aus['token'] = array(1, '', (int) $w['status'][0], $w['akku'][0] !== null ? (int) $w['akku'][0] : -1);
        list($l3, $info) = ro_miio_rufen($z, 'miIO.info', array());
        if ($l3 === 'ok' && is_array($info)) {
            $aus['modell'] = isset($info['model']) && is_string($info['model']) ? substr($info['model'], 0, 60) : '';
            $aus['firmware'] = isset($info['fw_ver']) && is_scalar($info['fw_ver']) ? substr((string) $info['fw_ver'], 0, 30) : '';
        }
        unset($info);
        $aus['bekannt'] = ro_miot_modell_bekannt($aus['modell']);
        $tab = ro_miot_tabelle($aus['modell']);
        // Statusname nach der Tabelle: b106bk zaehlt 6 wischt / 7 saugt+wischt, c103 umgekehrt.
        $sn = (int) $aus['token'][2];
        $aus['status_schluessel'] = isset($tab['statusname'][$sn]) ? $tab['statusname'][$sn] : 'MIOT_STATUS_' . max(0, min(10, $sn));
        if ($aus['modell'] !== '' && preg_match('/^[a-z0-9_.\-]{3,60}\z/', $aus['modell'])) {
            ro_write_json(ro_tmpdir() . '/miot_modell_' . $dev . '.json',
                array('modell' => $aus['modell'], 'firmware' => $aus['firmware'], 'adresse' => (string) $r['ip']));
        }
        list($l4, $w4) = ro_miot_lesen($z, ro_miot_belegung($tab));
        if ($l4 === 'ok') {
            $roh = array();
            foreach ($w4 as $k => $v) { $roh[] = $k . '=' . ($v[0] === null ? '-' : (is_scalar($v[0]) ? (string) $v[0] : 'json')) . '/' . (int) $v[1]; }
            $aus['roh'] = substr(implode(' ', $roh), 0, 160);
        }
        $aus['raeume'] = ro_miot_raeume_roh($z, $tab);
        ro_write_json(ro_tmpdir() . '/info_' . $dev . '.json',
            array('hersteller' => 'Xiaomi', 'modell' => $aus['modell'], 'valetudo' => ''));
    } else {
        $aus['token'] = array(0, $lage === 'token' ? 'TOKEN' : ($lage === 'fehler' ? 'MIIO ' . (int) $code : 'KEINE_ANTWORT'), -1, -1);
    }
    ro_miio_schliessen($z);
    ro_write_json($cache, $aus);
    return $aus;
}

/** Raum-IDs roh fuer den Reiter Test nach der Tabelle (hoechstens 120 Zeichen); 'MIOT <code>' wenn das Geraet ablehnt. */
function ro_miot_raeume_roh(array &$z, array $tab)
{
    $rt = $tab['raeume'];
    $kurz = function ($v) { return substr((string) (is_scalar($v) ? $v : json_encode($v)), 0, 120); };
    if ($rt[0] === 'eigenschaft') {
        list($l, $w) = ro_miot_lesen($z, array('raeume' => array($rt[1], $rt[2])));
        if ($l !== 'ok') { return null; }
        return $w['raeume'][0] === null ? ('MIOT ' . (int) $w['raeume'][1]) : $kurz($w['raeume'][0]);
    }
    // ('aktion', siid, aiid, siid_karte, piid_karte, piid_ausgabe): erst die Karten-Nummer, dann die Abfrage-Aktion.
    list($l, $w) = ro_miot_lesen($z, array('karte' => array($rt[3], $rt[4])));
    if ($l !== 'ok') { return null; }
    if ($w['karte'][0] === null || !is_numeric($w['karte'][0])) { return 'MIOT ' . (int) $w['karte'][1]; }
    list($l2, $res, $code) = ro_miio_rufen($z, 'action', array('did' => 'raeume', 'siid' => $rt[1], 'aiid' => $rt[2],
        'in' => array(array('piid' => $rt[4], 'value' => (int) $w['karte'][0]))));
    if ($l2 === 'fehler') { return 'MIIO ' . (int) $code; }
    if ($l2 !== 'ok' || !is_array($res)) { return null; }
    if (isset($res['code']) && (int) $res['code'] !== 0) { return 'MIOT ' . (int) $res['code']; }
    foreach ((isset($res['out']) && is_array($res['out'])) ? $res['out'] : array() as $o) {
        if (is_array($o) && isset($o['piid']) && (int) $o['piid'] === (int) $rt[5] && array_key_exists('value', $o)) {
            return $kurz($o['value']);
        }
    }
    return 'MIOT ' . (isset($res['code']) ? (int) $res['code'] : -1);
}

/* ==================================================================
 * Token aus der Xiaomi-Cloud holen (Gruppe 28, 1.1.23; Entscheidung "Token-Beschaffung", Empfehlung A) - seit dem
 * dritten Nachbau (27.10.2026) ueber das gemeinsame Stammmodul xiaomi_cloud.php (seit 1.1.24 Fassung 1.0.1, Werkzeuge/gemeinsam,
 * byte-gleich verteilt wie Befehlsbruecke/Sprachmodul; dasselbe Modul wie im BLE-Scanner NG). Ablauf (Anmeldung,
 * Captcha-Bild, Zweitfaktor Mail/SMS, Geraeteliste), Herkunft (Xiaomi-cloud-tokens-extractor, MIT) und der Umgang mit
 * den Geheimnissen stehen im Kopf des Moduls; die Zwischenstaende bleiben data/plugins/<ordner>/cloud_*.json (0600,
 * hoechstens 10 Minuten). Linieneigen bleiben: Oberflaeche (index.php), Sprachtexte der Lagen ([CLOUD]) und die
 * Uebernahme in die Roboterzeilen (seit 1.1.24 Mehrfachauswahl: ro_token_mehrere()).
 * ================================================================== */

/**
 * Das Stammmodul laden und seinen Ablageordner auf den data-Ordner des Plugins setzen (bei jedem Aufruf - ro_paths()
 * kann sich in Proben aendern; ohne gesetzte Ablage legt das Modul nichts ab). Rueckgabe: der Filter dieser Linie fuer
 * xc_abruf() - nur Saugroboter (Modell xiaomi.vacuum.*), nur WLAN-Geraete mit Token.
 */
function ro_xc()
{
    require_once __DIR__ . '/xiaomi_cloud.php';
    xc_ablage(ro_datadir());
    return array('modelle' => array('xiaomi.vacuum.'), 'ble' => 0);
}

/**
 * Gruppe 37 (1.1.24, Bauvorschrift Inhalt 2; Vorbild Xiaomi Licht 0.9.1 xl_cloud_uebernehmen()): die angehakten
 * Eintraege der Auswahl mit EINEM Griff (xc_auswahl_mehrere(), Stammmodul 1.0.1; die Liste ist danach geloescht) in
 * die Roboterzeilen uebernehmen - alle mit EINER Anmeldung. Ersetzt ro_token_uebernehmen($index, $nr) (ein Roboter in
 * eine gewaehlte Zeile). Je Geraet in dieser Reihenfolge:
 *   1. Xiaomi-Zeile mit demselben Token (= derselbe Roboter): die Adresse wird aufgefrischt, wenn die Cloud eine andere
 *      nennt und keine andere Zeile sie traegt; Name und Nummer bleiben;
 *   2. Zeile mit derselben Adresse: Xiaomi-Zeile -> Token auffrischen. Valetudo-Zeile -> Geraetetyp Xiaomi und Token NUR,
 *      wenn die Cloud den Roboter als online meldet (ein Roboter mit Valetudo ist nicht in der Xiaomi-Cloud online; ein
 *      veralteter Eintrag darf eine laufende Valetudo-Zeile nicht umstellen), sonst abgewiesen (VALETUDO);
 *   3. sonst die naechste freie Nummer 1..RO_ROBOTER_MAX (Name aus Mi Home, Port 80, Geraetetyp Xiaomi).
 * Gegenprobe wie bisher: nur Saugroboter-Modelle (xc_passt() mit dem Filter der Linie - eine Auswahl aus einem
 * Zwischenstand der Vorfassung kann anderes tragen) und 32-Hex-Token. Gespeichert wird EINMAL am Schluss. Die Token
 * reisen nur im Speicher; Meldungen nennen nur Namen. Rueckgabe array(lage, neu (Namen), aufgefrischt (Namen),
 * abgewiesen (Grund => Namen)) mit lage ok | WAHL (nichts angehakt, die Liste bleibt) | ABGELAUFEN | SPEICHERN.
 */
function ro_token_mehrere(array $indizes)
{
    $filter = ro_xc();
    $wahl = xc_auswahl_mehrere($indizes);
    if ($wahl === null) { return array('ABGELAUFEN', array(), array(), array()); }
    if (!$wahl) { return array('WAHL', array(), array(), array()); }
    $cfg = ro_config();
    $zeilen = array();
    foreach ((array) $cfg['robots'] as $r) { $zeilen[] = (array) $r; }
    $ipk = function ($w) { return strtolower(trim((string) $w)); };
    $neu = array(); $frisch = array(); $ab = array(); $angefasst = array();
    foreach ($wahl as $g) {
        if (!is_array($g)) { continue; }
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) (isset($g['name']) ? $g['name'] : '')));
        $name = function_exists('mb_substr') ? mb_substr($name, 0, 40, 'UTF-8') : substr($name, 0, 40);
        $modell = isset($g['modell']) ? (string) $g['modell'] : '';
        $zeigen = $name !== '' ? $name : ($modell !== '' ? $modell : '?');
        if (!xc_passt(array('model' => $modell, 'did' => isset($g['did']) ? (string) $g['did'] : ''), $filter)) {
            $ab['MODELL'][] = $zeigen;
            continue;
        }
        $tok = strtolower(trim((string) (isset($g['token']) ? $g['token'] : '')));
        if (!preg_match('/^[0-9a-f]{32}\z/', $tok)) {
            $ab['TOKEN_FORM'][] = $zeigen;
            continue;
        }
        $ip = (isset($g['ip']) && is_string($g['ip']) && preg_match('/^[\w\.\-]{1,253}\z/', $g['ip'])) ? $g['ip'] : '';
        $online = isset($g['online']) ? (int) $g['online'] : -1;
        // 1. Xiaomi-Zeile mit demselben Token = derselbe Roboter: Adresse auffrischen, wenn frei; Name/Nummer bleiben.
        $treffer = -1;
        foreach ($zeilen as $i => $z) {
            if (isset($z['typ'], $z['token']) && $z['typ'] === 'miot' && strtolower((string) $z['token']) === $tok
                    && $ipk(isset($z['ip']) ? $z['ip'] : '') !== '') {
                $treffer = $i;
                break;
            }
        }
        if ($treffer >= 0) {
            if ($ip !== '' && $ipk($zeilen[$treffer]['ip']) !== $ipk($ip)) {
                $belegt = false;
                foreach ($zeilen as $i => $z) {
                    if ($i !== $treffer && $ipk(isset($z['ip']) ? $z['ip'] : '') === $ipk($ip)) { $belegt = true; }
                }
                if (!$belegt) { $zeilen[$treffer]['ip'] = $ip; }
            }
            $angefasst[$treffer] = true;
            $frisch[] = $zeigen;
            continue;
        }
        // 2. Zeile mit derselben Adresse: Xiaomi-Zeile -> Token; Valetudo-Zeile nur, wenn die Cloud ihn online meldet.
        if ($ip !== '') {
            foreach ($zeilen as $i => $z) {
                if ($ipk(isset($z['ip']) ? $z['ip'] : '') === $ipk($ip)) { $treffer = $i; break; }
            }
        }
        if ($treffer >= 0) {
            if (isset($angefasst[$treffer])) {
                $ab['IP_DOPPELT'][] = $zeigen;
                continue;
            }
            $ist_miot = isset($zeilen[$treffer]['typ']) && $zeilen[$treffer]['typ'] === 'miot';
            if (!$ist_miot && $online !== 1) {
                $ab['VALETUDO'][] = $zeigen;
                continue;
            }
            $zeilen[$treffer]['typ'] = 'miot';
            $zeilen[$treffer]['token'] = $tok;
            $angefasst[$treffer] = true;
            $frisch[] = $zeigen;
            continue;
        }
        if ($ip === '') {
            $ab['KEINE_IP'][] = $zeigen;
            continue;
        }
        // 3. naechste freie Nummer; Zeilen ohne Adresse sind ungenutzt (ro_robots_aus) und weichen einer neuen Zeile.
        $wirk = ro_robots_aus(array('robots' => $zeilen));
        $nr = 0;
        for ($n = 1; $n <= RO_ROBOTER_MAX; $n++) { if (!isset($wirk[$n])) { $nr = $n; break; } }
        if ($nr > 0) {
            foreach ($zeilen as $i => $z) {
                if ($ipk(isset($z['ip']) ? $z['ip'] : '') === '' && isset($z['nr']) && (int) $z['nr'] === $nr) { unset($zeilen[$i]); }
            }
            if (count($zeilen) >= RO_ROBOTER_MAX) {
                foreach ($zeilen as $i => $z) {
                    if ($ipk(isset($z['ip']) ? $z['ip'] : '') === '') { unset($zeilen[$i]); break; }
                }
            }
        }
        if ($nr === 0 || count($zeilen) >= RO_ROBOTER_MAX) {
            $ab['VOLL'][] = $zeigen;
            continue;
        }
        $zeilen[] = array('nr' => $nr, 'name' => $name !== '' ? $name : ('Saugroboter ' . $nr), 'ip' => $ip, 'port' => 80,
                          'user' => '', 'pass' => '', 'typ' => 'miot', 'token' => $tok);
        end($zeilen);
        $angefasst[key($zeilen)] = true;
        $neu[] = $zeigen;
    }
    $tok = '';
    unset($wahl, $g);
    if ($neu || $frisch) {
        $cfg['robots'] = array_values($zeilen);
        if (!ro_config_speichern($cfg)) { return array('SPEICHERN', array(), array(), $ab); }
    }
    return array('ok', $neu, $frisch, $ab);
}

/** Die Auswahlliste fuer eine zweite Anzeige (nichts angehakt): nur Name, Modell, Adresse, Region, online - nie der Token. */
function ro_xc_zeigen($liste)
{
    $aus = array();
    foreach ((array) $liste as $i => $g) {
        if (!is_array($g)) { continue; }
        $aus[] = array('i' => (int) $i, 'name' => isset($g['name']) ? (string) $g['name'] : '',
                       'modell' => isset($g['modell']) ? (string) $g['modell'] : '', 'ip' => isset($g['ip']) ? (string) $g['ip'] : '',
                       'region' => isset($g['region']) ? (string) $g['region'] : '',
                       'online' => (isset($g['online']) && in_array($g['online'], array(0, 1), true)) ? $g['online'] : -1);
    }
    return $aus;
}

/** Meldungen zum Ergebnis von ro_token_mehrere(): array(gute, schlechte) - Klartext (die Oberflaeche maskiert), nur Namen. */
function ro_xc_meldungen(array $erg)
{
    list($lage, $neu, $frisch, $ab) = $erg;
    $gut = array();
    $schlecht = array();
    if ($lage === 'ABGELAUFEN') { return array(array(), array(ro_t('CLOUD.U_ABGELAUFEN'))); }
    if ($lage === 'WAHL') { return array(array(), array(ro_t('CLOUD.U_WAHL'))); }
    if ($lage === 'SPEICHERN') {
        $schlecht[] = ro_t('CLOUD.U_SPEICHERN');
    } else {
        $gut[] = sprintf(ro_t('CLOUD.M_ERGEBNIS'), count($neu), count($frisch));
    }
    $namen = function ($k) use ($ab) { return empty($ab[$k]) ? '' : implode(', ', $ab[$k]); };
    if ($namen('VOLL') !== '') { $schlecht[] = sprintf(ro_t('CLOUD.U_VOLL'), RO_ROBOTER_MAX, $namen('VOLL')); }
    if ($namen('KEINE_IP') !== '') { $schlecht[] = sprintf(ro_t('CLOUD.U_KEINE_IP'), $namen('KEINE_IP')); }
    if ($namen('IP_DOPPELT') !== '') { $schlecht[] = sprintf(ro_t('CLOUD.U_IP_DOPPELT'), $namen('IP_DOPPELT')); }
    if ($namen('VALETUDO') !== '') { $schlecht[] = sprintf(ro_t('CLOUD.U_VALETUDO'), $namen('VALETUDO')); }
    if ($namen('TOKEN_FORM') !== '') { $schlecht[] = sprintf(ro_t('CLOUD.U_TOKEN_FORM'), $namen('TOKEN_FORM')); }
    if ($namen('MODELL') !== '') { $schlecht[] = sprintf(ro_t('CLOUD.U_MODELL'), $namen('MODELL')); }
    return array($gut, $schlecht);
}

/* ==================================================================
 * Gruppe 28 (1.1.23): Treiber Valetudo als eigener Geraeteteil, Meldungstexte, Spaetliste, Typwechsel, healthcheck
 * ================================================================== */

/**
 * Der Geraeteteil von ro_state() fuer eine Valetudo-Zeile (bis 1.1.22 der Rumpf von ro_state(), unveraendert bis auf
 * E1): /state, Statistik, Gesamtwerte, Verbrauchsteile, Ereignisse. Kam schon der Zustand nicht, sind die uebrigen
 * Abrufe verlorene Zeit - Rueckkehr mit ok 0 und $st['grund'] ('' = nicht erreichbar | ANMELDUNG <code>).
 *
 * E1 (Gruppe 28, Entscheidung 1): /state ueber ro_http() MIT Code. 401/403 heisst "Anmeldung abgewiesen" (Kennwort
 * pruefen), nicht "nicht erreichbar"; CODE bleibt 8. Der Stumm-Merker wirkt wie bisher: er steht nur bei "keine
 * Antwort" (Code 0) und wird bei jeder Antwort geloescht (C1).
 */
function ro_valetudo_state($dev, array $r, array $st, $vorher, array $cfg)
{
    $base = 'http://' . $r['ip'] . ':' . $r['port'] . '/api/v2/robot';
    // 1) Status - und mit ihm Anbauteile, Ladestation und die Stufen.
    //    Alle drei stecken in DERSELBEN Antwort und wurden bis 1.0.14
    //    weggeworfen; sie kosten keinen zusaetzlichen Abruf.
    if (ro_stumm($dev)) {
        return $st;               // "nicht erreichbar" - ohne eigenen Grund (der Kopf sagt "Adresse pruefen")
    }
    list($roh, $hcode) = ro_http($base . '/state', array('method' => 'GET', 'timeout' => 2, 'ignore_errors' => true,
        'user_agent' => 'LoxBerry Saugroboter', 'header' => ro_kopfzeilen($r)));
    if ($hcode === 0) { ro_stumm_setzen($dev); } else { ro_stumm_loeschen($dev); }
    $j = @json_decode((string) $roh, true);
    if (!is_array($j) || !isset($j['attributes'])) {
        $st['grund'] = ($hcode === 401 || $hcode === 403) ? 'ANMELDUNG ' . $hcode : '';
        return $st;
    }
    $st['ok'] = 1;
    $s = ro_attr($j['attributes'], 'StatusStateAttribute');
    if ($s) {
        $st['code'] = ro_state_code(isset($s['value']) ? $s['value'] : '');
        /* Der Fehlercode kommt aus error.vendorErrorCode, NICHT aus
         * metaData.error_code (gibt es in Valetudo nicht). */
        if (isset($s['error']) && is_array($s['error'])) {
            if (!empty($s['error']['message'])) { $st['fehlertext'] = (string) $s['error']['message']; }
            if (isset($s['error']['vendorErrorCode'])) {
                // 1.1.38: nur im Feldbereich (FEHLER bis 100000), sonst -1 und eine Protokollzeile je Wechsel.
                $ro_fz = preg_replace('/[^0-9]/', '', (string) $s['error']['vendorErrorCode']);
                ro_feld_messwert($st, $dev, 'fehler', $s['error']['vendorErrorCode'],
                    ($ro_fz === '' ? 0 : (strlen($ro_fz) > 15 ? null : (int) $ro_fz)), 'vendorErrorCode');
            }
            if (isset($s['error']['severity']['level'])) {
                $st['fstufe'] = ro_fstufe_code($s['error']['severity']['level']);
            }
            if (isset($s['error']['subsystem'])) {
                $st['fteil'] = ro_fteil_code($s['error']['subsystem']);
            }
        }
        if ($st['code'] === 9 && $st['fehler'] === 0) { $st['fehler'] = 1; }
    }
    $b = ro_attr($j['attributes'], 'BatteryStateAttribute');
    if ($b) {
        // Gruppe 2 (1.1.22, E2): ohne "level" meldet das Geraet keinen Akkustand - -1, nicht 0 ("leer").
        // 1.1.38: im Feldbereich (BATT 0 bis 100 %), sonst -1 und eine Protokollzeile je Wechsel.
        if (isset($b['level'])) {
            ro_feld_messwert($st, $dev, 'batterie', $b['level'], is_numeric($b['level']) ? (int) $b['level'] : null, 'level');
        } else {
            $st['batterie'] = -1;
        }
        $st['laedt'] = (isset($b['flag']) && $b['flag'] === 'charging') ? 1 : 0;
    }
    // Valetudo: AttachmentStateAttribute, type = dustbin | watertank | mop
    foreach (ro_attr_alle($j['attributes'], 'AttachmentStateAttribute') as $a) {
        $an = !empty($a['attached']) ? 1 : 0;
        $typ = isset($a['type']) ? strtolower((string) $a['type']) : '';
        if ($typ === 'dustbin')   { $st['behaelter'] = $an; }
        if ($typ === 'watertank') { $st['wassertank'] = $an; }
        if ($typ === 'mop')       { $st['wischer'] = $an; }
    }
    // Valetudo: DockStatusStateAttribute
    $d = ro_attr($j['attributes'], 'DockStatusStateAttribute');
    if ($d) { $st['dock'] = ro_dock_code(isset($d['value']) ? $d['value'] : ''); }
    // Valetudo: PresetSelectionStateAttribute, type = fan_speed | water_grade | operation_mode
    foreach (ro_attr_alle($j['attributes'], 'PresetSelectionStateAttribute') as $a) {
        $typ = isset($a['type']) ? strtolower((string) $a['type']) : '';
        $wert = isset($a['value']) ? $a['value'] : '';
        if ($typ === 'fan_speed')      { $st['saugstufe'] = ro_stufe_code($wert); }
        if ($typ === 'water_grade')    { $st['wasserstufe'] = ro_stufe_code($wert); }
        if ($typ === 'operation_mode') { $st['modus'] = ro_modus_code($wert); }
    }

    // 2) Statistik aktuell
    $j = @json_decode((string) ro_get($base . '/capabilities/CurrentStatisticsCapability', 2, $dev), true);
    $st['teil_ok']['statistik'] = ro_ist_liste($j) ? 1 : 0;
    /* 1.1.37: nur im Feldbereich (ro_bilanz_wert()), sonst -1 und eine Protokollzeile mit dem Rohwert je Wechsel.
     * Befund 12.11.2026: "time" 1794060600 wurde bis 1.1.36 zu 29901010 min. */
    $st['bilanz_roh'] = array();
    $ro_bil_gesehen = array();
    foreach ((array) $j as $e) {
        if (!isset($e['type']) || !isset($e['value'])) { continue; }
        $ro_bil_art = $e['type'] === 'area' ? 'flaeche' : ($e['type'] === 'time' ? 'dauer' : '');  // cm2 -> m2, s -> min
        if ($ro_bil_art === '') { continue; }
        list($st[$ro_bil_art], $ro_bil_roh) = ro_bilanz_wert($ro_bil_art, $e['value']);
        if ($ro_bil_roh !== '') { $st['bilanz_roh'][$ro_bil_art] = $ro_bil_roh; }
        $ro_bil_gesehen[$ro_bil_art] = $ro_bil_roh;
    }
    foreach ($ro_bil_gesehen as $ro_bil_art => $ro_bil_roh) { ro_bilanz_melden($dev, $ro_bil_art, $ro_bil_roh); }
    // 3) Statistik gesamt
    $j = @json_decode((string) ro_get($base . '/capabilities/TotalStatisticsCapability', 2, $dev), true);
    $st['teil_ok']['gesamt'] = ro_ist_liste($j) ? 1 : 0;
    $gz = null;
    foreach ((array) $j as $e) {
        if (!isset($e['type']) || !isset($e['value'])) { continue; }
        // 1.1.38: Flaeche (cm2 -> m2) und Anzahl nur im Feldbereich, sonst -1 und eine Protokollzeile je Wechsel.
        if ($e['type'] === 'area') {
            ro_feld_messwert($st, $dev, 'flaeche_gesamt', $e['value'],
                is_numeric($e['value']) ? round(((float) $e['value']) / 10000, 1) : null, 'area');
        }
        if ($e['type'] === 'time') { $gz = $e['value']; }
        if ($e['type'] === 'count') {
            ro_feld_messwert($st, $dev, 'anzahl_gesamt', $e['value'], is_numeric($e['value']) ? (int) $e['value'] : null, 'count');
        }
    }
    // Nachbau 26.10. spaet: Gesamtzeit mit Plausibilitaet (Befund "Gesamt ... 498443.5 h") - ro_gesamt_stunden().
    if ($gz !== null) {
        list($st['dauer_gesamt'], $st['dauer_gesamt_einheit']) = ro_gesamt_stunden($gz, $st['anzahl_gesamt']);
    }
    // 4) Verbrauchsmaterialien
    $j = @json_decode((string) ro_get($base . '/capabilities/ConsumableMonitoringCapability', 2, $dev), true);
    $st['teil_ok']['verbrauch'] = ro_ist_liste($j) ? 1 : 0;
    foreach ((array) $j as $e) {
        $typ = isset($e['type']) ? $e['type'] : '';
        $sub = isset($e['subType']) ? $e['subType'] : '';
        if (!isset($e['remaining']['value'])) { continue; }
        $wert = (float) $e['remaining']['value'];
        $einheit = isset($e['remaining']['unit']) ? strtolower((string) $e['remaining']['unit']) : 'minutes';
        $feld = ro_verbrauch_feld($typ, $sub);
        if ($feld === '') {
            // Nicht verschlucken - nennen. Der Reiter Test zeigt die Liste.
            $st['material_fremd'][] = $typ . '/' . ($sub !== '' ? $sub : 'none');
            continue;
        }
        /* 1.1.38: nur im Feldbereich - Prozent 0 bis 100, Stunden 0 bis 10000. Bis 1.1.37 bog max(0, min(100, ...))
         * einen Prozentwert still zurecht, und negative Minuten ergaben Stunden unter -1. Sonst -1 und eine
         * Protokollzeile je Wechsel. */
        if ($einheit === 'percent') {
            ro_feld_messwert($st, $dev, $feld, $e['remaining']['value'],
                is_numeric($e['remaining']['value']) ? (int) round($wert) : null, 'remaining (%)', 0, 100);
        } else {
            // minutes -> Stunden, abgerundet.
            ro_feld_messwert($st, $dev, $feld, $e['remaining']['value'],
                is_numeric($e['remaining']['value']) ? (int) floor($wert / 60) : null, 'remaining (min)');
        }
    }
    $warn_h = max(0, (int) $cfg['warn_hours']);
    $warn_p = max(0, (int) $cfg['warn_prozent']);
    /* C3, Teilausfall: was nicht als Liste kam, kommt aus der letzten
     * Messung - VOR der Warnschwelle, damit MATWARN zu den Werten passt. */
    foreach (array('statistik', 'gesamt', 'verbrauch') as $g) {
        if (empty($st['teil_ok'][$g])) { $st = ro_teil_uebernehmen($st, $vorher, $g); }
    }
    $prozent = ro_verbrauch_prozentfelder();
    foreach (array('buerste_haupt', 'buerste_seite', 'buerste_seite2', 'filter', 'filter2',
                   'sensor', 'raeder', 'mop', 'dock_buerste', 'dock_filter',
                   'dock_behaelter', 'reiniger') as $k) {
        $grenze = in_array($k, $prozent, true) ? $warn_p : $warn_h;
        if ($st[$k] >= 0 && $st[$k] <= $grenze) { $st['material_warn'] = 1; }
    }
    // 5) Valetudos Ereignisliste. WELCHER Pfad gilt, entscheidet das Geraet - siehe ro_ereignisse().
    $ev = ro_ereignisse($dev);
    $st['evlesbar'] = is_array($ev) ? 1 : 0;
    if (is_array($ev)) {
        foreach ($ev as $e) {
            if (!is_array($e) || !empty($e['processed'])) { continue; }
            $st['event']++;
            $c = ro_event_code(isset($e['__class']) ? $e['__class'] : '');
            if ($c === 1) { $st['evmuell'] = 1; }
            $st['evtyp'] = $c;
            $st['evtext'] = ro_event_text($c);
            $st['evid'] = isset($e['id']) ? (string) $e['id'] : '';
            $st['evoffen'][] = array('id' => $st['evid'], 'typ' => $c);     // 1.1.30 (SR-3)
        }
        // 1.1.38: die Zahl der offenen Ereignisse nur im Feldbereich (EVENT bis 99), sonst -1 und eine Protokollzeile.
        // Die Liste evoffen bleibt vollstaendig; die Meldungen gehen weiter je Ereignis (ro_events_check()).
        ro_feld_messwert($st, $dev, 'event', count($ev) . ' Eintraege, ' . $st['event'] . ' offen', $st['event'], 'events');
    }
    return $st;
}

/** Der Grund eines Ausfalls fuer die Protokollzeile (deutsch - das Protokoll ist keine Oberflaeche). Nie der Token. */
function ro_ausfall_grund_text($typ, $grund)
{
    $g = (string) $grund;
    if (strpos($g, 'ANMELDUNG') === 0) { return 'Anmeldung abgewiesen, HTTP ' . substr($g, 10) . ' - Kennwort pruefen'; }
    if ($typ === 'miot') { return 'Xiaomi MIoT: ' . ($g !== '' ? $g : 'KEINE_ANTWORT'); }
    return 'nicht erreichbar';
}

/** Der Grund eines Ausfalls fuer Reiter Test und Kopf (Sprachdatei, [MELDUNG] GRUND_*). */
function ro_ausfall_grund_anzeige($grund)
{
    $g = (string) $grund;
    if ($g === '') { return ''; }
    if (strpos($g, 'ANMELDUNG') === 0) { return sprintf(ro_t('MELDUNG.GRUND_ANMELDUNG'), (int) substr($g, 10)); }
    if (strpos($g, 'MIIO') === 0) { return sprintf(ro_t('MELDUNG.GRUND_MIIO'), (int) substr($g, 5)); }
    $k = 'MELDUNG.GRUND_' . preg_replace('/[^A-Z_]/', '', $g);
    $t = ro_t($k);
    return $t !== $k ? $t : $g;
}

/** Die Verbrauchsteile der Wartungsmeldung - EINE Liste (Schluessel MELDUNG.TEIL_<FELD>). */
function ro_meldung_teile()
{
    return array('filter', 'filter2', 'buerste_haupt', 'buerste_seite', 'buerste_seite2', 'sensor', 'raeder', 'mop',
                 'dock_buerste', 'dock_filter', 'dock_behaelter', 'reiniger');
}

/** Alle Schluessel aus [MELDUNG], die der Code bilden kann (E-E11: Pruefzeile im Reiter Test). */
function ro_meldung_schluessel()
{
    $s = array('MELDUNG.STATUS_UPDATE', 'MELDUNG.FERTIG', 'MELDUNG.FERTIG_BILANZ', 'MELDUNG.FEHLER', 'MELDUNG.FEHLER_MIT',
               'MELDUNG.EREIGNIS', 'MELDUNG.WARTUNG', 'MELDUNG.GRUSS', 'MELDUNG.FEHLER_MIOT',
               'MELDUNG.GRUND_ANMELDUNG', 'MELDUNG.GRUND_MIIO');
    foreach (array(0, 1, 2, 3, 4, 5, 8, 9) as $c) { $s[] = 'MELDUNG.STATUS_' . $c; }
    for ($c = 1; $c <= 8; $c++) { $s[] = 'MELDUNG.EVENT_' . $c; }
    foreach (ro_meldung_teile() as $k) { $s[] = 'MELDUNG.TEIL_' . strtoupper($k); }
    for ($c = 0; $c <= 10; $c++) { $s[] = 'MELDUNG.MIOT_STATUS_' . $c; }
    foreach (array('OPENSSL', 'TOKEN_FORM', 'TOKEN_FEHLT', 'NETZ', 'KEIN_GRUSS', 'TOKEN', 'KEINE_ANTWORT') as $g) {
        $s[] = 'MELDUNG.GRUND_' . $g;
    }
    return $s;
}

/**
 * Pruefzeile [MELDUNG] (E-E11; die Linie hat keinen Spracherzeuger): de und en tragen gleich viele Schluessel, und
 * jeder Schluessel, den der Code bilden kann, ist in BEIDEN Dateien da. Rueckgabe array(Stand, Text).
 */
function ro_meldung_pruefen()
{
    $p = ro_paths();
    $pfad = ($p['lbhome'] !== '' && is_dir($p['lbhome'] . '/templates/plugins/' . $p['plugin'] . '/lang'))
        ? $p['lbhome'] . '/templates/plugins/' . $p['plugin'] . '/lang' : dirname(dirname(__DIR__)) . '/templates/lang';
    $de = @parse_ini_file($pfad . '/language_de.ini', true, INI_SCANNER_RAW);
    $en = @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW);
    if (!is_array($de) || !is_array($en) || !isset($de['MELDUNG'], $en['MELDUNG'])) {
        return array(0, ro_t('PRUEF.MELDUNG_UNLESBAR'));
    }
    $fehlt = array();
    foreach (ro_meldung_schluessel() as $k) {
        $s = substr($k, 8);
        if (!isset($de['MELDUNG'][$s]) || !isset($en['MELDUNG'][$s])) { $fehlt[] = $s; }
    }
    $nd = count($de['MELDUNG']); $ne = count($en['MELDUNG']);
    if ($fehlt || $nd !== $ne) {
        return array(0, sprintf(ro_t('PRUEF.MELDUNG_AB'), $nd, $ne, implode(', ', $fehlt)));
    }
    return array(1, sprintf(ro_t('PRUEF.MELDUNG_OK'), $nd, count(ro_meldung_schluessel())));
}

/**
 * Gruppe 28 (1.1.23, N7; Bauart G26/G27): Spaetschluessel mit GELTENDEM Wert - fehlen sie in einer Sicherung (aelter
 * als 1.1.23), gilt der geltende Wert, nicht die Vorgabe; sonst schaltete ein Zurueckspielen einer laufenden Anlage den
 * Lesezweig ab. Seit 1.1.39 nennt das Sicherungsmodul ihn in der Meldung (fehlt => behalten).
 */
function ro_spaet_geltend()
{
    return array('endpunkt_ein');
}

/**
 * Gesamtzeit aus TotalStatisticsCapability (Valetudo: ValetudoDataPoint TYPES.TIME "in seconds", MQTT-Handle mit
 * Unit.SECONDS; Roborock reicht clean_time aus get_clean_summary unveraendert durch - Quelle Hypfer/Valetudo, Zweig
 * master, gelesen 26.10.2026) -> Stunden. Befund am Geraet 26.10.: Anzeige "498443.5 h" bei 458 Reinigungen. Das
 * Plugin teilt seit jeher durch 3600 - der Rohwert war also rund 1,79 Mrd.; als Sekunden 56 Jahre, als Millisekunden
 * 498 h (65 min je Reinigung, passend zu rund 60 m2 je Reinigung). Deshalb mit Plausibilitaet ueber die Anzahl:
 *   Sekunden, wenn hoechstens 6 h je Reinigung (ohne Anzahl: hoechstens 100000 h);
 *   sonst Millisekunden, wenn das 30 s bis 6 h je Reinigung ergibt (ohne Anzahl: hoechstens 100000 h);
 *   sonst -1 (nicht plausibel - lieber "meldet das Geraet nicht" als eine Zahl, die keiner glauben kann).
 * Rueckgabe array(Stunden mit einer Stelle | -1, 's' | 'ms' | 'unplausibel'). Die Einheit steht im Reiter Test.
 */
function ro_gesamt_stunden($roh, $anzahl)
{
    if (!is_numeric($roh) || (float) $roh < 0) { return array(-1, 'unplausibel'); }
    $sek = (float) $roh;
    $n = (int) $anzahl;
    $passt = function ($s) use ($n) {
        if ($n > 0) { return $s / $n >= 30 && $s / $n <= 6 * 3600; }
        return $s <= 100000 * 3600;
    };
    if ($sek == 0 || ($n > 0 ? $sek / $n <= 6 * 3600 : $passt($sek))) { return array(round($sek / 3600, 1), 's'); }
    if ($passt($sek / 1000)) { return array(round($sek / 3600000, 1), 'ms'); }
    return array(-1, 'unplausibel');
}

/*
 * 1.1.37: Dauer und Flaeche der LETZTEN Reinigung nur im Feldbereich.
 *
 * Befund 12.11.2026 (am Geraet gemessen, Roborock S5 mit Valetudo 2026.05.0): der Miniserver meldete fuer saugrobo_dauer
 * "Ausserhalb des Wertebereichs", im Broker lag retained saugrobo/dauer 29901010. Valetudo reicht clean_time ohne
 * Umrechnung oder Pruefung durch (RoborockValetudoRobot.js: currentStatistics.time = parseInt(data["clean_time"])),
 * das Plugin teilte bis 1.1.36 ohne Pruefung durch 60. 29901010 x 60 = 1794060600 liegt 35 bis 95 s vor dem Zeitpunkt
 * "letzte Reinigung" in last_1.json (1794060665 = 07.11.2026 15:11:05 MEZ) - der Rohwert passt zu einem
 * Unix-Zeitstempel (Schluss, am Roboter nicht gemessen). Der Xiaomi-Treiber prueft dieselben Werte (ro_miot_zusatz_abbilden()), die Gesamtzeit prueft
 * ro_gesamt_stunden(); der Valetudo-Zweig der letzten Reinigung war die Luecke.
 *
 * Grenzen: dieselben wie im Xiaomi-Treiber und wie der Feldbereich der Vorlage (ro_felder(): DAUER -1 bis 600 min,
 * FLAECHE -1 bis 1000 m2) - EINE Stelle, ro_felder(). Ausserhalb: -1 (die -1-Regel, "meldet das Geraet nicht"), keine
 * Umdeutung (kein Raten, ob es Millisekunden oder ein Zeitstempel sind), und eine Protokollzeile mit dem Rohwert.
 */
function ro_bilanz_grenzen()
{
    $f = ro_felder();
    return array('dauer' => array(0, (float) $f['DAUER'][2], 'min'), 'flaeche' => array(0, (float) $f['FLAECHE'][2], 'm2'));
}

/**
 * Ein Rohwert der aktuellen Statistik von Valetudo (Dauer in s, Flaeche in cm2) in den Feldwert (min, m2 mit einer
 * Stelle). Rueckgabe array(Wert | -1, '' | Rohwert als Text, hoechstens 40 Zeichen). Geprueft wird der Wert, der
 * hinausginge (die Dauer gerundet auf Minuten, die Flaeche ungerundet), vor jeder Umwandlung in eine ganze Zahl.
 */
function ro_bilanz_wert($art, $roh)
{
    $g = ro_bilanz_grenzen();
    $text = is_scalar($roh) ? (string) $roh : (string) json_encode($roh);
    $text = substr(preg_replace('/[\x00-\x1f\x7f]/', '?', $text), 0, 40);
    if (!isset($g[$art]) || !is_numeric($roh)) { return array(-1, $text !== '' ? $text : '?'); }
    $v = $art === 'dauer' ? round(((float) $roh) / 60) : ((float) $roh) / 10000;
    if (is_nan($v) || $v < $g[$art][0] || $v > $g[$art][1]) { return array(-1, $text); }
    return array($art === 'dauer' ? (int) $v : round($v, 1), '');
}

/**
 * Die Protokollzeile zu ro_bilanz_wert(): EINMAL je Wechsel des Rohwerts (ro_log_if_changed(), Merker
 * /tmp/<ordner>/last_bilanz_<art>_<n>.txt) und eine Zeile, wenn der Wert wieder im Bereich liegt.
 */
function ro_bilanz_melden($dev, $art, $roh)
{
    $g = ro_bilanz_grenzen();
    if (!isset($g[$art])) { return; }
    $key = 'bilanz_' . $art . '_' . max(1, (int) $dev);
    $merker = ro_tmpdir() . '/last_' . $key . '.txt';
    if ((string) $roh !== '') {
        ro_log_if_changed($key, 'Roboter ' . max(1, (int) $dev) . ': '
            . ($art === 'dauer' ? 'Dauer' : 'Flaeche') . ' der letzten Reinigung vom Geraet nicht plausibel - Rohwert '
            . ($art === 'dauer' ? 'time=' . $roh . ' s' : 'area=' . $roh . ' cm2') . ', erlaubt ' . (int) $g[$art][0]
            . ' bis ' . (int) $g[$art][1] . ' ' . $g[$art][2] . '; gesendet wird -1 (ohne Messung).');
        return;
    }
    if (is_file($merker)) {
        ro_log($key . ': Roboter ' . max(1, (int) $dev) . ': ' . ($art === 'dauer' ? 'Dauer' : 'Flaeche')
            . ' der letzten Reinigung wieder im Wertebereich.');
        @unlink($merker);
    }
}

/**
 * Ein gespeicherter Zustand (gemessen_N.json, auch einer Vorfassung) oder ein gesendeter Wert: Dauer/Flaeche ausserhalb
 * des Feldbereichs (oder keine Zahl) werden -1. -1 bleibt -1. Sonst uebernaehmen Ausfall und Teilausfall den alten
 * Rohwert, und HTTP-Zeile und Oberflaeche zeigten ihn weiter.
 */
function ro_bilanz_gespeichert(array $st)
{
    foreach (ro_bilanz_grenzen() as $k => $b) {
        if (!array_key_exists($k, $st)) { continue; }
        $v = $st[$k];
        if (is_numeric($v) && ((float) $v == -1 || ((float) $v >= $b[0] && (float) $v <= $b[1]))) { continue; }
        $st[$k] = -1;
    }
    /* 1.1.38: dieselbe Regel fuer die uebrigen Messwerte mit Feldbereich (ro_feld_grenzen()). */
    foreach (ro_feld_grenzen() as $k => $b) {
        if (!array_key_exists($k, $st) || isset(ro_bilanz_grenzen()[$k])) { continue; }
        $v = $st[$k];
        if (is_numeric($v) && ((float) $v == -1 || ((float) $v >= $b[0] && (float) $v <= $b[1]))) { continue; }
        $st[$k] = -1;
    }
    return $st;
}

/*
 * 1.1.38: die uebrigen Messwerte nur im Feldbereich - Bauart 1.1.37 (ro_bilanz_*), Nachtpruefung 12.11.2026. Bis
 * 1.1.37 gingen neun Stellen ohne Pruefung oder still zurechtgebogen hinaus: Valetudo Batterie, Fehlercode, Gesamt
 * Flaeche, Gesamt Anzahl, Verbrauchsteile in Minuten (floor(/60), auch negativ unter -1), Verbrauchsteile in Prozent
 * (max(0, min(100, ...)) bog still zurecht), Zahl der offenen Ereignisse; Xiaomi Fehlercode (max(0, ...) bog negative
 * still auf 0, ohne Obergrenze); Xiaomi Dauer, Flaeche, Akku und Verbrauchsteile setzten -1 ohne Protokollzeile.
 *
 * Grenzen aus ro_felder() (Spalten 1 und 2) - EINE Stelle. Die -1 der Untergrenze ist das Zeichen "meldet das Geraet
 * nicht" und kein Messwert: als Messwert gilt ab 0. Ausserhalb oder keine Zahl: -1, keine Umdeutung, eine
 * Protokollzeile mit dem Rohwert je Wechsel (Merker /tmp/<ordner>/last_feld_<schluessel>_<n>.txt) und eine Zeile, wenn
 * der Wert wieder im Bereich liegt. Meldet das Geraet einen Wert gar nicht, bleibt es bei -1 ohne Zeile.
 * Rueckgabe: Schluessel des Zustands => array(untere Grenze, obere Grenze, Einheit, Feldname).
 */
function ro_feld_grenzen()
{
    static $aus = null;
    if ($aus !== null) { return $aus; }
    $f = ro_felder();
    $aus = array();
    foreach (array('batterie' => 'BATT', 'fehler' => 'FEHLER', 'flaeche_gesamt' => 'FLAECHEG',
                   'anzahl_gesamt' => 'ANZAHLG', 'event' => 'EVENT', 'filter' => 'FILTER', 'filter2' => 'FILTER2',
                   'buerste_haupt' => 'BHAUPT', 'buerste_seite' => 'BSEITE', 'buerste_seite2' => 'BSEITE2',
                   'sensor' => 'SENSOR', 'raeder' => 'RAEDER', 'mop' => 'MOP', 'dock_filter' => 'DOCKFILTER',
                   'dock_buerste' => 'DOCKBUERSTE', 'dock_behaelter' => 'DOCKBEHAELTER', 'reiniger' => 'REINIGER',
                   'dauer' => 'DAUER', 'flaeche' => 'FLAECHE') as $k => $n) {
        $aus[$k] = array(max(0, (float) $f[$n][1]), (float) $f[$n][2], (string) $f[$n][3], $n);
    }
    return $aus;
}

/**
 * Ein Messwert im Bereich $lo bis $hi? $wert ist der Wert, der hinausginge (schon umgerechnet, null = keine Zahl),
 * $roh der Wert des Geraets fuer die Protokollzeile. Rueckgabe array($wert | -1, '' | Rohwert als Text, hoechstens
 * 40 Zeichen). Bauart ro_bilanz_wert().
 */
function ro_messwert_pruefen($roh, $wert, $lo, $hi)
{
    $text = is_scalar($roh) ? (string) $roh : (string) json_encode($roh);
    $text = substr(preg_replace('/[\x00-\x1f\x7f]/', '?', $text), 0, 40);
    if ($wert === null || !is_numeric($wert) || is_nan((float) $wert) || (float) $wert < $lo || (float) $wert > $hi) {
        return array(-1, $text !== '' ? $text : '?');
    }
    return array($wert, '');
}

/**
 * Pruefen und melden in einem (1.1.38): setzt $st[$k] auf den Wert oder -1, merkt einen abgewiesenen Rohwert in
 * $st['feld_roh'][$k] (Reiter Test) und schreibt die Protokollzeile je Wechsel. $quelle nennt das Feld des Geraets
 * (level, vendorErrorCode, area, count, remaining, fault, ...). $lo/$hi nur, wenn enger als der Feldbereich (Prozent).
 * Rueckgabe: der gesetzte Wert.
 */
function ro_feld_messwert(array &$st, $dev, $k, $roh, $wert, $quelle, $lo = null, $hi = null)
{
    $g = ro_feld_grenzen();
    if (!isset($g[$k])) { $st[$k] = -1; return -1; }
    $lo = $lo === null ? $g[$k][0] : max($g[$k][0], (float) $lo);
    $hi = $hi === null ? $g[$k][1] : min($g[$k][1], (float) $hi);
    list($v, $text) = ro_messwert_pruefen($roh, $wert, $lo, $hi);
    if (!isset($st['feld_roh']) || !is_array($st['feld_roh'])) { $st['feld_roh'] = array(); }
    $dev = max(1, (int) $dev);
    $key = 'feld_' . $k . '_' . $dev;
    if ($text !== '') {
        $st['feld_roh'][$k] = $text;
        ro_log_if_changed($key, 'Roboter ' . $dev . ': ' . $g[$k][3] . ' vom Geraet nicht plausibel - Rohwert '
            . $quelle . '=' . $text . ', erlaubt ' . ro_zahl_text($lo) . ' bis ' . ro_zahl_text($hi)
            . ($g[$k][2] !== '' ? ' ' . $g[$k][2] : '') . '; gesendet wird -1 (ohne Messung).');
    } else {
        unset($st['feld_roh'][$k]);
        $merker = ro_tmpdir() . '/last_' . $key . '.txt';
        if (is_file($merker)) {
            ro_log($key . ': Roboter ' . $dev . ': ' . $g[$k][3] . ' wieder im Wertebereich.');
            @unlink($merker);
        }
    }
    $st[$k] = $v;
    return $v;
}

/** Eine Grenze fuer die Protokollzeile: ganze Zahl ohne Nachkommastelle, sonst mit Punkt. */
function ro_zahl_text($z)
{
    return ((float) $z == floor((float) $z)) ? (string) (int) $z : (string) $z;
}

/**
 * Pruefzeile Reiter Test (1.1.37): liegen die Werte jedes Roboters im Feldbereich (ro_felder(), ohne ALTER - das sagt
 * PRUEF.CRON), und hat der letzte Abruf einen Rohwert der Reinigungsbilanz abgewiesen? Aus den schon geholten
 * Zustaenden, keine neue Abfrage. Rueckgabe array(Stand 1 | 0 | 2, Text).
 */
function ro_bilanz_pruefen(array $zustaende)
{
    if (!$zustaende) { return array(2, ro_t('PRUEF.KEIN_ROBOTER')); }
    $g = ro_bilanz_grenzen();
    $befund = array();
    $werte = 0;
    $gemessen = 0;
    foreach ($zustaende as $n => $st) {
        if (!is_array($st) || (empty($st['ok']) && empty($st['messung_ts']))) { continue; }
        $gemessen++;
        foreach ((isset($st['bilanz_roh']) && is_array($st['bilanz_roh'])) ? $st['bilanz_roh'] : array() as $art => $roh) {
            if (!isset($g[$art])) { continue; }
            $befund[] = sprintf(ro_t('PRUEF.BILANZ_ROH'), (int) $n, ro_t($art === 'dauer' ? 'PRUEF.BILANZ_DAUER' : 'PRUEF.BILANZ_FLAECHE'),
                (string) $roh, (int) $g[$art][0], (int) $g[$art][1]);
        }
        // 1.1.38: die abgewiesenen Rohwerte der uebrigen Messwerte (ro_feld_messwert()).
        $fg = ro_feld_grenzen();
        foreach ((isset($st['feld_roh']) && is_array($st['feld_roh'])) ? $st['feld_roh'] : array() as $k => $roh) {
            if (!isset($fg[$k])) { continue; }
            $befund[] = sprintf(ro_t('PRUEF.FELD_ROH'), (int) $n, $fg[$k][3], (string) $roh, ro_zahl_text($fg[$k][0]),
                ro_zahl_text($fg[$k][1]));
        }
        $st['dev'] = (int) $n;
        foreach (ro_felder() as $name => $f) {
            if ($name === 'ALTER') { continue; }
            $v = ro_feldwert($name, $st);
            $werte++;
            if (!is_numeric($v) || (float) $v < (float) $f[1] || (float) $v > (float) $f[2]) {
                $befund[] = sprintf(ro_t('PRUEF.BILANZ_AUSSEN'), (int) $n, $name, (string) $v, (string) $f[1], (string) $f[2]);
            }
        }
    }
    if ($gemessen === 0) { return array(2, ro_t('PRUEF.NICHTS_GEMESSEN')); }
    if ($befund) { return array(0, implode('; ', $befund)); }
    return array(1, sprintf(ro_t('PRUEF.BILANZ_OK'), $werte, $gemessen));
}

/**
 * Gruppe 28 (1.1.23, N3/N4, E-E17): wechselt eine Geraetenummer beim Speichern Typ oder Adresse, gelten ihre
 * Zwischenspeicher nicht mehr - state_N, gemessen_N, segments_N, caps_N, info_N, dnd_N, stumm_N, mqtt_gesendet_N,
 * miot_diag_N (der naechste Lauf misst neu und schickt den vollen Satz). Rueckgabe: die verworfenen Nummern.
 */
function ro_wechsel_verwerfen($vorher, $nachher)
{
    $alt = ro_robots_aus($vorher);
    $neu = ro_robots_aus($nachher);
    $weg = array();
    $stand = array();
    foreach ($alt as $n => $r) { $stand[ro_gemessen_adresse($r)] = json_encode(ro_gemeldet_lesen($n)); }
    foreach ($alt as $n => $r) {
        if (isset($neu[$n]) && ro_gemessen_adresse($neu[$n]) === ro_gemessen_adresse($r)) { continue; }
        $weg[] = $n;
        foreach (array('state_%d.json', 'gemessen_%d.json', 'segments_%d.json', 'caps_%d.json', 'info_%d.json',
                       'dnd_%d.json', 'stumm_%d', 'mqtt_gesendet_%d.json', 'miot_diag_%d.json', 'miot_modell_%d.json',
                       // Nachbau 27.10.: die Meldung gehoerte zum alten Roboter dieser Nummer
                       'anntext_%d', 'annteile_%d.json', 'ann_%d', 'ev_%d.json') as $m) {
            @unlink(ro_tmpdir() . '/' . sprintf($m, $n));
        }
    }
    foreach ($alt + $neu as $n => $r) {     // was gemeldet ist, geht mit dem Roboter an seine neue Nummer
        $adr = isset($neu[$n]) ? ro_gemessen_adresse($neu[$n]) : '';
        if (isset($alt[$n]) && $adr === ro_gemessen_adresse($alt[$n])) { continue; }
        meld_merker_schreiben(ro_gemeldet_datei($n), isset($stand[$adr]) ? $stand[$adr] : '');
    }
    meld_umziehen(array_map('ro_gemessen_adresse', $alt), array_map('ro_gemessen_adresse', $neu), ro_ansage_k());
    return $weg;
}

/** Gruppe 28 (1.1.23, S19): liegt eine frische Upgrade-Marke (juenger als 3600 s, nicht aus der Zukunft)?
 *  1.1.43 (Frage 83, Entscheidung des Hausherrn 19.11.2026): dieselbe Regel wie der Takt-Stammblock
 *  (Werkzeuge/gemeinsam/takt_upgrade_marke.txt) - der INHALT ist die Unixzeit, nicht aus der Zukunft, juenger als
 *  3600 s; ohne Zahl oder aus der Zukunft gilt die Marke nicht. Bis 1.1.42 zaehlte die Aenderungszeit der Datei. */
function ro_upgrade_marke_frisch()
{
    $p = ro_paths();
    if ($p['lbhome'] === '') { return false; }
    $m = $p['lbhome'] . '/data/plugins/' . $p['plugin'] . '.upgrade_laeuft';
    clearstatcache(true, $m);
    if (!is_file($m)) { return false; }
    $roh = trim((string) @file_get_contents($m));
    if (preg_match('/^[0-9]{1,12}$/', $roh) !== 1) { return false; }
    $alter = time() - (int) $roh;
    return $alter >= -300 && $alter < 3600;
}

/** Die Fakten fuer den Healthcheck (gesund.php); schreibt nichts, legt auch den Zwischenordner unter /tmp nicht an. */
function ro_gesund_lage()
{
    $p = ro_paths();
    $cfg = ro_config(false);
    $robots = ro_robots_aus($cfg);
    $da = is_dir($p['tmp']);
    $lauf = $da ? ro_lauf_lesen() : array('verspaetet' => array());
    $alter = $da ? ro_lauf_alter() : -1;
    /* /tmp ist nach einem Neustart leer: bis zum Ablauf der Frist gilt ohne Messung kein Roboter als stumm. */
    $neu = gesund_laufzeit() >= 0 && gesund_laufzeit() < 900;
    $fremd = ro_cfg_lage()['fremd'];
    $b = array($fremd ? array(6, sprintf(ro_t('GESUND.FREMD'), gesund_aufzaehlung($fremd))) : null,
        $robots ? gesund_b_alter('LAUF', $alter, 900) : gesund_b_einrichten(ro_t('GESUND.KEIN_ROBOTER')));
    $fehlt = array(); $stumm = array(); $fehler = array(); $spaet = array(); $xiaomi = false; $erreicht = 0;
    foreach ($robots as $n => $r) {
        $xiaomi = $xiaomi || $r['typ'] === 'miot';
        if ($r['typ'] === 'miot' && $r['token'] === '') { $fehlt[] = ro_t('EINST.TOKEN') . ' – ' . $r['name']; continue; }
        if (in_array($n, $lauf['verspaetet'], true)) { $spaet[] = $r['name']; }
        $st = $da ? gesund_json($p['tmp'] . '/state_' . $n . '.json') : null;
        if ($st === null || $alter < 0 || $alter > 900) { continue; }
        $st += array('ok' => 0, 'messung_ts' => 0, 'grund' => '', 'code' => 0);
        if (!empty($st['ok'])) { $erreicht++; }
        if (time() - (int) $st['messung_ts'] <= 900) {
            if ((int) $st['code'] === 9) { $fehler[] = $r['name']; }
        } elseif ($st['grund'] === 'TOKEN' || strpos((string) $st['grund'], 'ANMELDUNG') === 0) {
            $b[] = array(4, sprintf(ro_t($r['typ'] === 'miot' ? 'GESUND.TOKEN_FALSCH' : 'GESUND.KENNWORT'), $r['name']));
        } elseif (!$neu) {
            $stumm[] = $r['name'];
        }
    }
    $b[] = gesund_b_fehlt($fehlt);
    $b[] = $xiaomi && !extension_loaded('openssl') ? array(4, ro_t('GESUND.OPENSSL')) : null;
    $b[] = gesund_b_stumm($stumm);
    $b[] = $fehler ? array(6, sprintf(ro_t('GESUND.FEHLER'), gesund_aufzaehlung($fehler))) : null;
    $b[] = $spaet ? array(6, sprintf(ro_t('GESUND.VERSPAETET'), gesund_aufzaehlung($spaet))) : null;
    $mqtt = !empty($cfg['mqtt_enabled']);
    return array('bereit' => (bool) $robots, 'befunde' => $b,
        'gut' => gesund_gut('LAUF', $alter, sprintf(ro_t('GESUND.ERREICHBAR'), $erreicht, count($robots))),
        'mqtt' => $mqtt ? 'udp' : '', 'haken' => $mqtt ? ro_mqtt_v2_soll() : null);
}

/* ==================================================================
 * Nachbau 27.10.2026 (zweiter Geraetetest; ENTSCHEIDUNGEN_GRUPPE28 Nachtrag 27.10.): bis zu 5 Roboter,
 * Minutenbudget, Werte des T12 (Verbrauchsmaterial, letzte Reinigung, Wischwasser), "Letzte Meldung" abloesen.
 * ================================================================== */

/** Hoechstzahl der Roboterzeilen - EINE Zahl fuer Formular, Pruefung/Sicherung, Geraetenummer, Endpunkt ?dev=,
 *  Bruecke ({nr} 2-5 in bin/befehle_zuordnung.php), Vorlagen und Cloud-Uebernahme. Bis zur Probe 1.1.23: 2. */
define('RO_ROBOTER_MAX', 5);

/**
 * Minutenbudget: die Abfragen eines Minutenlaufs (bin/cron.php) brauchen hoechstens RO_LAUF_FRIST Sekunden - Rest bis
 * 60 s fuer Meldungen/Ansagen, MQTT und den Waechter der Bruecke. Vor jedem Roboter wird sein SCHLIMMSTER FALL
 * (ro_lauf_kosten()) gegen die Restzeit gehalten; reicht sie nicht, wird er in diesem Lauf ausgelassen ("verspaetet":
 * lauf.json, Kopf, healthcheck, Protokoll; ueber MQTT geht fuer ihn nichts, der Broker behaelt den letzten Stand).
 * Der Start wandert je Lauf um einen Roboter weiter (Zaehler), damit ein Auslassen nie dauerhaft denselben trifft.
 */
define('RO_LAUF_FRIST', 40);

/**
 * Schlimmster Fall eines Roboters im Minutenlauf in Sekunden, aus den Fristen der Abrufe (ohne Zwischenspeicher):
 *   Valetudo  /state 2 s (ohne Antwort: Ende) + Statistik 2 + Gesamt 2 + Verbrauch 2 + Ereignisse bis 3 Pfade x 2 = 14
 *   Xiaomi    Gruss 2 x 1 s (ohne Gruss: Ende) + miIO.info 2 x (2 + 1) s nur ohne gueltiges miot_modell_N.json
 *             (ohne Antwort: Ende) + get_properties 2 x (2 + 1) s (ohne Antwort: Ende) + Zusatzwerte 1 x (2 + 1) s
 *             = 2 + 6 + 6 + 3 = 17, mit Modell im Zwischenspeicher 11
 *   0         stumm (Merker 60 s), ohne Token
 * Die Fristen von PHP gelten je Lesevorgang (http-Strom) bzw. je Datagramm (miIO).
 */
function ro_lauf_kosten(array $r, $dev)
{
    $dev = (int) $dev;
    if ($r['typ'] === 'miot') {
        if (trim((string) $r['token']) === '' || ro_stumm($dev)) { return 0; }
        $f = ro_tmpdir() . '/miot_modell_' . $dev . '.json';
        $c = (is_file($f) && time() - (int) @filemtime($f) < 86400) ? json_decode((string) @file_get_contents($f), true) : null;
        $info = (is_array($c) && isset($c['adresse']) && $c['adresse'] === (string) $r['ip']) ? 0 : 6;
        return 2 + $info + 6 + 3;
    }
    return ro_stumm($dev) ? 0 : 14;
}

/** Die Reihenfolge des Minutenlaufs: ab Position (Zaehler mod Anzahl), dann ringsum. */
function ro_lauf_reihenfolge(array $nrn, $zaehler)
{
    sort($nrn);
    if (!$nrn) { return array(); }
    $s = ((int) $zaehler) % count($nrn);
    return array_merge(array_slice($nrn, $s), array_slice($nrn, 0, $s));
}

/** Valetudo-Stufe als Name (Umkehrung von ro_stufe_code(); -1 -> ''). */
function ro_stufe_name($code)
{
    $m = array(0 => 'off', 1 => 'min', 2 => 'low', 3 => 'medium', 4 => 'high', 5 => 'max', 6 => 'turbo', 7 => 'custom');
    return isset($m[(int) $code]) ? $m[(int) $code] : '';
}

/**
 * Die Zusatzwerte des T12 (b106bk-Tabelle 'zusatz', am Geraet gelesen 27.10.2026, Gerätetest 3b) in die Felder des
 * Zustands - DIESELBEN Felder und Einheiten wie beim Valetudo-Treiber:
 *   seite_h/haupt_h/filter_h/mop_h (Spezifikation: hours)  -> buerste_seite/buerste_haupt/filter/mop, Reststunden
 *                                                            (Valetudo: remaining minutes / 60, abgerundet)
 *   seite_pct/haupt_pct/filter_pct/mop_pct (percentage)     -> <feld>_pct, nur Seite und JSON (kein MQTT-Thema)
 *   dauer 7/22 (0-360, ohne Einheit: Minuten)               -> dauer, min (Valetudo: s / 60)
 *   flaeche 7/23 (0-1200, ohne Einheit: m2)                 -> flaeche, m2 (Valetudo: cm2 / 10000)
 *   wasser 7/6 water-state (0 Low, 1 Mid, 2 High)           -> wasserstufe 2/3/4 (Valetudo low/medium/high)
 * Ausserhalb des Feldbereichs (ro_felder()) oder nicht gemeldet: -1.
 */
function ro_miot_zusatz_abbilden(array $st, array $w, array $tab, $dev = 1)
{
    $wert = function ($n) use ($w) {
        return (isset($w[$n]) && $w[$n][0] !== null && is_numeric($w[$n][0])) ? $w[$n][0] + 0 : null;
    };
    /* 1.1.38: ausserhalb des Feldbereichs wie bisher -1, dazu jetzt eine Protokollzeile je Wechsel
     * (ro_feld_messwert()); meldet der Roboter einen Wert gar nicht (oder keine Zahl), bleibt es bei -1 - bei keiner
     * Zahl mit Zeile. Grenzen aus ro_felder(): Verbrauchsteile 0 bis 10000 h, Dauer 0 bis 600 min, Flaeche 0 bis
     * 1000 m2; die Prozentwerte (kein Feld, nur Seite und JSON) 0 bis 100. */
    $da = function ($n) use ($w) { return isset($w[$n]) && $w[$n][0] !== null; };
    foreach (array('seite_h' => 'buerste_seite', 'haupt_h' => 'buerste_haupt', 'filter_h' => 'filter', 'mop_h' => 'mop') as $q => $k) {
        $st[$k] = $da($q) ? (int) ro_feld_messwert($st, $dev, $k, $w[$q][0], $wert($q), $q) : -1;
    }
    foreach (array('seite_pct' => 'buerste_seite_pct', 'haupt_pct' => 'buerste_haupt_pct', 'filter_pct' => 'filter_pct',
                   'mop_pct' => 'mop_pct') as $q => $k) {
        $v = $wert($q);
        if (!$da($q)) { $st[$k] = -1; continue; }
        list($v, $ro_pt) = ro_messwert_pruefen($w[$q][0], $v, 0, 100);
        $st[$k] = (int) $v;
        $ro_pk = 'feld_' . $k . '_' . max(1, (int) $dev);
        if ($ro_pt !== '') {
            ro_log_if_changed($ro_pk, 'Roboter ' . max(1, (int) $dev) . ': ' . $q . ' vom Geraet nicht plausibel - Rohwert '
                . $q . '=' . $ro_pt . ', erlaubt 0 bis 100 %; gesetzt wird -1 (ohne Messung).');
        } elseif (is_file(ro_tmpdir() . '/last_' . $ro_pk . '.txt')) {
            ro_log($ro_pk . ': Roboter ' . max(1, (int) $dev) . ': ' . $q . ' wieder im Wertebereich.');
            @unlink(ro_tmpdir() . '/last_' . $ro_pk . '.txt');
        }
    }
    $st['dauer'] = $da('dauer') ? (int) ro_feld_messwert($st, $dev, 'dauer', $w['dauer'][0], $wert('dauer'), 'dauer') : -1;
    if ($da('flaeche')) {
        $f = ro_feld_messwert($st, $dev, 'flaeche', $w['flaeche'][0], $wert('flaeche'), 'flaeche');
        $st['flaeche'] = $f === -1 ? -1 : round((float) $f, 1);
    } else {
        $st['flaeche'] = -1;
    }
    $s = $wert('wasser');
    $st['wasserstufe'] = ($s !== null && isset($tab['wasser'][(int) $s])) ? $tab['wasser'][(int) $s] : -1;
    return $st;
}

/** Die Felder der Zusatzwerte, die bei einem Teilausfall aus der letzten Messung kommen (ausser den Gruppen). */
function ro_miot_zusatz_felder()
{
    return array('buerste_seite_pct', 'buerste_haupt_pct', 'filter_pct', 'mop_pct', 'wasserstufe');
}

/**
 * "Letzte Meldung" abloesen (Nachtrag 27.10.: "Letzte Meldung ... MIoT-Fehler 2105" stammte aus der alten Fassung).
 * Seit diesem Nachbau liegt neben anntext_N der Beileger annteile_N.json (Anlass => Satz). Meldet der Roboter in
 * diesem Lauf KEINEN Fehler (ok 1, Code nicht 9, fehler 0), faellt der Fehlerteil weg; bleibt nichts, verschwinden
 * Text, Beileger und das Meldefenster ann_N. Ein Text OHNE passenden Beileger (Altform einer frueheren Fassung,
 * Herkunft unbekannt) wird dann ganz abgeloest. Es entsteht KEINE neue Meldung (kein "fertig", keine Ansage);
 * ein verbleibender Rest behaelt seine Dateizeit (24-h-Grenze von ro_meldung_lesen()).
 * Rueckgabe '' (nichts zu tun) | 'teil' | 'weg'.
 */
function ro_meldung_abloesen($dev, array $st)
{
    $dev = (int) $dev;
    if (!isset($st['ok']) || (int) $st['ok'] !== 1 || (int) $st['code'] === 9 || (int) $st['fehler'] > 0) { return ''; }
    $tf = ro_tmpdir() . '/anntext_' . $dev;
    $jf = ro_tmpdir() . '/annteile_' . $dev . '.json';
    if (!is_file($tf)) { if (is_file($jf)) { @unlink($jf); } return ''; }
    $alt = trim((string) @file_get_contents($tf));
    $j = is_file($jf) ? json_decode((string) @file_get_contents($jf), true) : null;
    $form = is_array($j) && isset($j['teile']) && is_array($j['teile']) && implode(' ', $j['teile']) === $alt;
    $rest = array();
    if ($form) {
        if (!array_key_exists('fehler', $j['teile'])) { return ''; }
        $rest = $j['teile'];
        unset($rest['fehler']);
    }
    if ($rest) {
        $mt = (int) @filemtime($tf);
        @file_put_contents($tf, implode(' ', $rest));
        if ($mt > 0) { @touch($tf, $mt); }
        ro_write_json($jf, array('teile' => $rest, 'ts' => isset($j['ts']) ? (int) $j['ts'] : $mt));
        ro_log('Meldung Roboter ' . $dev . ': Fehlerteil abgeloest (kein Fehler mehr), Rest ' . implode(', ', array_keys($rest)));
        return 'teil';
    }
    @unlink($tf);
    @unlink($jf);
    @unlink(ro_tmpdir() . '/ann_' . $dev);
    ro_log('Meldung Roboter ' . $dev . ': letzte Meldung abgeloest (kein Fehler mehr' . ($form ? '' : ', Altform ohne Beileger') . ')');
    return 'weg';
}

/* Der Escape-Helfer gehoert in die Bibliothek, nicht in
 * index.php: sonst steht er dem Endpunkt und jedem weiteren
 * Aufrufer nicht zur Verfuegung (Hausform, REGELN_2). */
function rb_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

/* ==================================================================
 * 1.1.31: Automatik "Saugen, wenn alle weg sind" - Abnehmer haus/anwesenheit (Regeln/07, Haus-Themen Nr. 15)
 * ==================================================================
 *
 * Gelesen werden genau zwei Themen des Anbieters (BLE-Scanner NG, Reiter Einstellungen "Anwesenheit fuer andere Plugins
 * bereitstellen"):
 *   haus/anwesenheit/jemand   1 = jemand da, 0 = alle mit Aussage weg, '-' = ohne Aussage (retained)
 *   haus/anwesenheit/zaehler  0...999 alle 30 s, nie retained - das Lebenszeichen des Anbieters
 * Verwendet wird jemand nur, solange sich der Zaehler binnen 120 s LIVE geaendert hat. Aus Stille, '-' oder einem
 * fehlenden Wert folgt NIE "alle weg": die Automatik tut dann nichts (auch kein Heimschicken).
 *
 * Technik nach der Hausform der Linien ohne Dauerdienst (Abfahrts-Assistent 1.6.32, abfahrt_haus_*): der Minutenlauf
 * startet hoechstens einen abgekoppelten Leser (bin/cron.php --haus-lesen, eigene Sperre haus_lesen.lock) und wartet
 * nie auf ihn. Der Leser bleibt bis 65 s am Broker, bis der Zaehler einmal live kam, und schreibt haus_quellen.json;
 * der naechste Minutenlauf und die Oberflaeche nehmen den letzten Stand. Das Plugin schreibt nichts unter haus/.
 *
 * Gesteuert wird nur ueber die vorhandenen Befehle start und home (ro_befehl_ausfuehren(), Quelle 'auto') - fuer
 * Valetudo und Xiaomi dieselben Wege wie aus Loxone. Zurueckgeschickt wird nur eine Reinigung, die die Automatik
 * selbst gestartet hat (Merker auto_<n>.json im Datenordner, uebersteht einen Neustart).
 */

/** Frist der Haus-Themen (Regeln/07 Nr. 15). */
define('RO_HAUS_FRIST', 120);
/** Die Themen, die gelesen werden - nur diese zwei. */
define('RO_HAUS_JEMAND', 'haus/anwesenheit/jemand');
define('RO_HAUS_ZAEHLER', 'haus/anwesenheit/zaehler');
/* 1.1.33: Kalender aus FerienFeiertage (Regeln/07, haus/kalender) - nur, wenn die Automatik eine Kalenderwahl traegt.
 * Verwendet nur bei datum = heute und Zaehler binnen 120 s live geaendert; sonst startet die Automatik nicht. */
define('RO_KAL_DATUM', 'haus/kalender/datum');
define('RO_KAL_FEIERTAG', 'haus/kalender/heute/feiertag');
define('RO_KAL_RUHETAG', 'haus/kalender/heute/ruhetag');
define('RO_KAL_ZAEHLER', 'haus/kalender/zaehler');

/** 1.1.33: Braucht der Leser den Kalender? Nur mit Kalenderwahl und eingeschalteter Automatik. */
function ro_auto_braucht_kalender($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $a = ro_auto_einst(isset($cfg['auto']) ? $cfg['auto'] : null);
    if ($a['kalender'] === '') { return false; }
    foreach (array_keys(ro_robots_aus($cfg)) as $n) { if (ro_auto_ein($a, $n)) { return true; } }
    return false;
}

/** 1.1.33: Kalenderteil eines Sitzungsergebnisses einarbeiten (rein) - Ablage unter 'kal' in haus_quellen.json. */
function ro_kalender_merken(array $alt, array $erg, $jetzt)
{
    $k = (isset($alt['kal']) && is_array($alt['kal']) ? $alt['kal'] : array())
        + array('datum' => '', 'feiertag' => '', 'ruhetag' => '', 'zaehler' => null, 'seit' => 0);
    $w = isset($erg['werte']) && is_array($erg['werte']) ? $erg['werte'] : array();
    if (array_key_exists(RO_KAL_ZAEHLER, $w) && !empty($erg['live'][RO_KAL_ZAEHLER])
            && (string) $w[RO_KAL_ZAEHLER] !== (string) $k['zaehler']) {
        $k['zaehler'] = (string) $w[RO_KAL_ZAEHLER];
        $k['seit'] = (int) $jetzt;
    }
    foreach (array('datum' => RO_KAL_DATUM, 'feiertag' => RO_KAL_FEIERTAG, 'ruhetag' => RO_KAL_RUHETAG) as $s => $t) {
        if (array_key_exists($t, $w)) { $k[$s] = substr(trim((string) $w[$t]), 0, 10); }
    }
    $alt['kal'] = $k;
    return $alt;
}

/**
 * 1.1.33: Lage des Kalenders fuer heute (rein). Rueckgabe array(lage, wert): lage ok | schweigt (Zaehler nicht frisch)
 * | anderer_tag (datum nicht heute) | unbekannt (kein 0/1); wert 1 = der gewaehlte Tag ist heute, 0 = nicht.
 */
function ro_kalender_lage(array $c, $art, $jetzt)
{
    $k = isset($c['kal']) && is_array($c['kal']) ? $c['kal'] : array();
    $seit = isset($k['seit']) ? (int) $k['seit'] : 0;
    if (!($seit > 0 && $seit <= (int) $jetzt && (int) $jetzt - $seit <= RO_HAUS_FRIST)) { return array('schweigt', -1); }
    if (!isset($k['datum']) || (string) $k['datum'] !== date('Ymd', $jetzt)) { return array('anderer_tag', -1); }
    $w = isset($k[$art]) ? (string) $k[$art] : '';
    return ($w === '1' || $w === '0') ? array('ok', (int) $w) : array('unbekannt', -1);
}

/** Die Vorgaben des Blocks 'auto' (ab Werk fuer keinen Roboter an). */
function ro_auto_vorgaben()
{
    return array(
        'roboter' => array(),   // Geraetenummern mit "Automatisch saugen, wenn alle weg sind" - ab Werk keine
        'heim'    => 1,         // kommt jemand heim: eine von der Automatik gestartete Reinigung zur Station schicken
        'minuten' => 10,        // so lange muessen alle weg sein (1-240)
        'von'     => '09:00',   // Zeitfenster, Ortszeit; von = bis heisst rund um die Uhr
        'bis'     => '18:00',
        'akku'    => 80,        // Mindestladung in % (10-100)
        /* 1.1.33 (Wunsch des Hausherrn 07.11.2026), beide ab Werk ohne Wirkung: */
        'kalender' => '',       // '' keine Einschraenkung | feiertag | ruhetag (Sonn- und Feiertage) - aus FerienFeiertage
        'raeume'   => array(),  // Geraetenummer => Raum-IDs ("1,4", Valetudo auch "1,4x2"); fehlt/leer = ganze Wohnung
    );
}

/** 1.1.33: die Kalenderwahl der Automatik - eine Liste fuer Formular, Pruefung und Entscheidung. */
function ro_auto_kalender_werte()
{
    return array('', 'feiertag', 'ruhetag');
}

/** 1.1.33: Raum-IDs fuer die Automatik - bis 16 IDs zu hoechstens 4 Ziffern, Valetudo dazu "x1".."x9" (Durchgaenge). */
function ro_auto_raeume_ok($w, $typ = 'valetudo')
{
    if (!is_string($w)) { return false; }
    return preg_match($typ === 'miot' ? '/^\d{1,4}(,\d{1,4}){0,15}\z/' : '/^\d{1,4}(,\d{1,4}){0,15}(x[1-9])?\z/', $w) === 1;
}

/** Eine Uhrzeit HH:MM? */
function ro_auto_uhrzeit_ok($w)
{
    return is_string($w) && preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]\z/', $w) === 1;
}

/** Der Block in geltender Form: fehlende Eintraege mit ihrer Vorgabe (Upgrade), Zahlen als Zahl, Nummern sortiert. */
function ro_auto_einst($w)
{
    $v = ro_auto_vorgaben();
    if (!is_array($w)) { return $v; }
    $aus = $v;
    if (isset($w['roboter']) && is_array($w['roboter'])) {
        $nrn = array();
        foreach ($w['roboter'] as $nr) {
            if (ro_ganz_ok($nr, 1, RO_ROBOTER_MAX)) { $nrn[(int) $nr] = (int) $nr; }
        }
        ksort($nrn);
        $aus['roboter'] = array_values($nrn);
    }
    if (isset($w['heim']) && (is_int($w['heim']) || is_string($w['heim']))) { $aus['heim'] = ((string) $w['heim'] === '1') ? 1 : 0; }
    if (isset($w['minuten']) && ro_ganz_ok($w['minuten'], 1, 240)) { $aus['minuten'] = (int) $w['minuten']; }
    if (isset($w['akku']) && ro_ganz_ok($w['akku'], 10, 100)) { $aus['akku'] = (int) $w['akku']; }
    foreach (array('von', 'bis') as $k) {
        if (isset($w[$k]) && ro_auto_uhrzeit_ok($w[$k])) { $aus[$k] = $w[$k]; }
    }
    if (isset($w['kalender']) && is_string($w['kalender']) && in_array($w['kalender'], ro_auto_kalender_werte(), true)) {
        $aus['kalender'] = $w['kalender'];
    }
    if (isset($w['raeume']) && is_array($w['raeume'])) {
        foreach ($w['raeume'] as $nr => $ids) {
            if (ro_ganz_ok($nr, 1, RO_ROBOTER_MAX) && ro_auto_raeume_ok($ids) && $ids !== '') { $aus['raeume'][(string) (int) $nr] = $ids; }
        }
        ksort($aus['raeume']);
    }
    return $aus;
}

/** Die zweite Wache fuer den Block (ro_wert_pruefen()): '' oder der Grund. */
function ro_auto_pruefen($w)
{
    if (!is_array($w)) { return ro_t('GRUND.LISTE'); }
    foreach ($w as $k => $x) {
        if (!in_array((string) $k, array_keys(ro_auto_vorgaben()), true)) { return sprintf(ro_t('GRUND.SCHALTER'), (string) $k); }
    }
    if (isset($w['roboter'])) {
        if (!is_array($w['roboter']) || count($w['roboter']) > RO_ROBOTER_MAX) { return ro_t('AUTO.GRUND_ROBOTER'); }
        foreach ($w['roboter'] as $nr) {
            if (!ro_ganz_ok($nr, 1, RO_ROBOTER_MAX)) { return ro_t('AUTO.GRUND_ROBOTER'); }
        }
    }
    if (isset($w['heim']) && !((is_int($w['heim']) || is_string($w['heim'])) && in_array((string) $w['heim'], array('0', '1'), true))) {
        return ro_t('GRUND.NULL_EINS');
    }
    if (isset($w['minuten']) && !ro_ganz_ok($w['minuten'], 1, 240)) { return sprintf(ro_t('GRUND.BEREICH'), 1, 240); }
    if (isset($w['akku']) && !ro_ganz_ok($w['akku'], 10, 100)) { return sprintf(ro_t('GRUND.BEREICH'), 10, 100); }
    foreach (array('von', 'bis') as $k) {
        if (isset($w[$k]) && !ro_auto_uhrzeit_ok($w[$k])) { return ro_t('AUTO.GRUND_UHRZEIT'); }
    }
    if (isset($w['kalender']) && !(is_string($w['kalender']) && in_array($w['kalender'], ro_auto_kalender_werte(), true))) {
        return ro_t('AUTO.GRUND_KALENDER');
    }
    if (isset($w['raeume'])) {
        if (!is_array($w['raeume']) || count($w['raeume']) > RO_ROBOTER_MAX) { return ro_t('AUTO.GRUND_RAEUME'); }
        foreach ($w['raeume'] as $nr => $ids) {
            if (!ro_ganz_ok($nr, 1, RO_ROBOTER_MAX) || !ro_auto_raeume_ok($ids) || $ids === '') { return ro_t('AUTO.GRUND_RAEUME'); }
        }
    }
    return '';
}

/** Ist fuer diesen Roboter die Automatik an? */
function ro_auto_ein(array $a, $n)
{
    return in_array((int) $n, $a['roboter'], true);
}

/** Liegt $jetzt im Fenster von-bis (Ortszeit)? von = bis: immer; von > bis: ueber Mitternacht. */
function ro_auto_im_fenster($von, $bis, $jetzt)
{
    if (!ro_auto_uhrzeit_ok($von) || !ro_auto_uhrzeit_ok($bis)) { return false; }
    $m = function ($s) { return (int) substr($s, 0, 2) * 60 + (int) substr($s, 3, 2); };
    $v = $m($von);
    $b = $m($bis);
    $j = (int) date('G', $jetzt) * 60 + (int) date('i', $jetzt);
    if ($v === $b) { return true; }
    return $v < $b ? ($j >= $v && $j < $b) : ($j >= $v || $j < $b);
}

/* ---------------- Der Leser (abgekoppelt, wie Abfahrts-Assistent 1.6.32) ---------------- */

/**
 * Eine kurze Lesesitzung am Broker: CONNECT, SUBSCRIBE (QoS 0) auf genaue Themen, warten, bis jedes Thema aus $warten
 * einmal LIVE (Retain-Bit 0) kam oder $fenster Sekunden um sind, DISCONNECT. Abschrift von abfahrt_haus_sitzung()
 * (Abfahrts-Assistent 1.6.34) ohne Sendeteil. Das Kennwort steht nur im CONNECT-Paket - nie in einer Befehlszeile oder
 * im Protokoll. Rueckgabe array('lage' => ok|kein_broker|abgelehnt|zeit, 'werte' => Thema => Wert, 'live' => Thema => true).
 */
function ro_haus_sitzung(array $lesen, array $warten, $fenster)
{
    $aus = array('lage' => 'kein_broker', 'werte' => array(), 'live' => array());
    $p = ro_paths();
    if ($p['lbhome'] === '' || !is_file($p['general'])) { return $aus; }
    $gen = json_decode((string) @file_get_contents($p['general']), true);
    if (!is_array($gen)) { return $aus; }
    $m = array();
    if (isset($gen['Mqtt']) && is_array($gen['Mqtt'])) { $m = $gen['Mqtt']; }
    elseif (isset($gen['mqtt']) && is_array($gen['mqtt'])) { $m = $gen['mqtt']; }
    if (!$m) { return $aus; }
    $hol = function ($gross, $klein) use ($m) {
        if (isset($m[$gross])) { return (string) $m[$gross]; }
        return isset($m[$klein]) ? (string) $m[$klein] : '';
    };
    $host = trim($hol('Brokerhost', 'brokerhost'));
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $hol('Brokerport', 'brokerport');
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $benutzer = $hol('Brokeruser', 'brokeruser');
    $kennwort = $hol('Brokerpass', 'brokerpass');

    $soll = array();
    foreach ($lesen as $t) {
        $t = (string) $t;
        if ($t !== '' && strpbrk($t, '#+') === false) { $soll[$t] = true; }
    }
    $soll = array_slice(array_keys($soll), 0, 50);
    if (!$soll) { $aus['lage'] = 'ok'; return $aus; }
    $warte = array();
    foreach ($warten as $t) {
        if (in_array((string) $t, $soll, true)) { $warte[(string) $t] = true; }
    }
    $fenster = max(0.0, min(66.0, (float) $fenster));

    $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 2);
    if (!$s) { return $aus; }
    stream_set_timeout($s, 1);
    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };
    $lies_bis = microtime(true) + $fenster + 5.0;
    $lies = function ($n) use ($s, $lies_bis) {
        $d = '';
        while (strlen($d) < $n) {
            if (microtime(true) >= $lies_bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                $meta = stream_get_meta_data($s);
                if (!empty($meta['timed_out']) || !empty($meta['eof']) || feof($s)) { return null; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };
    $paket = function () use ($lies) {
        $k = $lies(1);
        if ($k === null) { return null; }
        $n = 0; $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };
    $merke = function ($pk) use (&$aus, $soll) {
        if (strlen($pk[1]) < 2) { return; }
        $tl = unpack('n', substr($pk[1], 0, 2));
        $t = substr($pk[1], 2, $tl[1]);
        $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
        if (!in_array($t, $soll, true)) { return; }
        $aus['werte'][$t] = (string) substr($pk[1], $versatz);
        if (!($pk[0] & 1)) { $aus['live'][$t] = true; }
    };

    $flags = 0x02;
    $nutz = $zk('srhaus' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;
        if ($kennwort !== '') { $flags |= 0x40; }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 90);
    if ($benutzer !== '') {
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    if (@fwrite($s, chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz) === false) {
        fclose($s);
        return $aus;
    }
    $ack = $paket();
    if ($ack === null || ($ack[0] >> 4) !== 2 || strlen($ack[1]) < 2) {
        fclose($s);
        $aus['lage'] = 'zeit';
        return $aus;
    }
    if (ord($ack[1][1]) !== 0) {
        fclose($s);
        $aus['lage'] = 'abgelehnt';
        return $aus;
    }
    $sub = pack('n', 1);
    foreach ($soll as $t) { $sub .= $zk($t) . chr(0); }
    @fwrite($s, chr(0x82) . $laenge(strlen($sub)) . $sub);
    $lage = 'zeit';
    $ende = microtime(true) + 3.0;
    while (microtime(true) < $ende) {
        $pk = $paket();
        if ($pk === null) { if (feof($s)) { break; } continue; }
        $art = $pk[0] >> 4;
        if ($art === 9) {
            $rc = (string) substr($pk[1], 2);
            if (strlen($rc) !== count($soll)) { break; }
            $lage = 'ok';
            for ($i = 0; $i < strlen($rc); $i++) {
                if (ord($rc[$i]) >= 0x80) { $lage = 'abgelehnt'; }
            }
            break;
        } elseif ($art === 3) {
            $merke($pk);
        }
    }
    $suback_zeit = microtime(true);
    if ($lage === 'ok') {
        $offen = function () use (&$aus, $warte) {
            foreach (array_keys($warte) as $t) { if (empty($aus['live'][$t])) { return true; } }
            return false;
        };
        $ende = $warte ? $suback_zeit + max(1.0, $fenster) : $suback_zeit + 1.0;
        while (microtime(true) < $ende && ($offen() || !$warte)) {
            $pk = $paket();
            if ($pk === null) { if (feof($s)) { break; } continue; }
            if (($pk[0] >> 4) === 3) { $merke($pk); }
        }
    }
    @fwrite($s, chr(0xE0) . chr(0));
    fclose($s);
    $aus['lage'] = $lage;
    return $aus;
}

/** Die Ablage des Lesers (Zwischenordner): jemand, zaehler, seit (letzte LIVE-Aenderung des Zaehlers), sitzung. */
function ro_haus_quellen_datei()
{
    return ro_tmpdir() . '/haus_quellen.json';
}

function ro_haus_quellen()
{
    $f = ro_haus_quellen_datei();
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return is_array($d) ? $d : array();
}

/**
 * Ein Sitzungsergebnis einarbeiten (rein, ohne Datei - der Probelauf prueft sie): 'jemand' = retained gelesener Wert
 * (ein bestaetigtes Abo ohne Wert heisst ''), 'zaehler' = zuletzt LIVE gesehener Zaehler, 'seit' = Zeitpunkt seiner
 * letzten Aenderung. Ein live gesehener, aber unveraenderter Zaehler verlaengert nichts (Anbieter klemmt).
 */
function ro_haus_merken(array $alt, array $erg, $jetzt)
{
    $c = $alt + array('jemand' => '', 'zaehler' => null, 'seit' => 0);
    $w = isset($erg['werte']) && is_array($erg['werte']) ? $erg['werte'] : array();
    if (array_key_exists(RO_HAUS_ZAEHLER, $w) && !empty($erg['live'][RO_HAUS_ZAEHLER])
            && (string) $w[RO_HAUS_ZAEHLER] !== (string) $c['zaehler']) {
        $c['zaehler'] = (string) $w[RO_HAUS_ZAEHLER];
        $c['seit'] = (int) $jetzt;
    }
    if (array_key_exists(RO_HAUS_JEMAND, $w)) {
        $c['jemand'] = substr(trim((string) $w[RO_HAUS_JEMAND]), 0, 8);
    } elseif (isset($erg['lage']) && $erg['lage'] === 'ok') {
        $c['jemand'] = '';
    }
    return $c;
}

/** Frisch? 0 < jetzt - seit <= 120 und seit nicht in der Zukunft (Uhr zurueckgestellt = nicht frisch). */
function ro_haus_frisch(array $c, $jetzt)
{
    $seit = isset($c['seit']) ? (int) $c['seit'] : 0;
    return $seit > 0 && $seit <= (int) $jetzt && (int) $jetzt - $seit <= RO_HAUS_FRIST;
}

/** Lage der Anwesenheit: da | weg | schweigt (Zaehler nicht frisch) | unbekannt (frisch, aber kein 0/1, z. B. '-'). */
function ro_anwesenheit_lage(array $c, $jetzt)
{
    if (!ro_haus_frisch($c, $jetzt)) { return 'schweigt'; }
    $w = isset($c['jemand']) ? (string) $c['jemand'] : '';
    return $w === '1' ? 'da' : ($w === '0' ? 'weg' : 'unbekannt');
}

/** Braucht die Automatik den Leser? Ja, wenn sie fuer einen eingerichteten Roboter an ist oder eine eigene Reinigung laeuft. */
function ro_auto_braucht_leser($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $a = ro_auto_einst(isset($cfg['auto']) ? $cfg['auto'] : null);
    foreach (array_keys(ro_robots_aus($cfg)) as $n) {
        if (ro_auto_ein($a, $n)) { return true; }
        $m = ro_auto_merker($n);
        if (!empty($m['lauf'])) { return true; }
    }
    return false;
}

function ro_haus_leser_sperre()
{
    return ro_tmpdir() . '/haus_lesen.lock';
}

/**
 * Aus dem Minutenlauf: hoechstens einen abgekoppelten Leser starten (bin/cron.php --haus-lesen), nie warten. Der Kind-
 * prozess erbt keine Deskriptoren (die Schale schliesst vor dem exec jede Nummer ueber 2 - sonst hielte er cron.lock
 * fest). Ohne Bedarf: haus_quellen.json weg, kein Leser. Rueckgabe aus | laeuft | gestartet | kein_start.
 */
function ro_haus_leser_starten($skript, $cfg = null)
{
    if (!ro_auto_braucht_leser($cfg)) {
        $d = ro_haus_quellen_datei();
        if (is_file($d)) { @unlink($d); }
        return 'aus';
    }
    $fh = @fopen(ro_haus_leser_sperre(), 'ce');
    if ($fh === false) { return 'kein_start'; }
    if (!flock($fh, LOCK_EX | LOCK_NB)) {
        fclose($fh);
        return 'laeuft';
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY)
            && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' ' . escapeshellarg($skript) . ' --haus-lesen';
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Der abgekoppelte Leser selbst (--haus-lesen): eigene Sperre, bis $fenster s am Broker. Rueckgabe laeuft | aus | Lage. */
function ro_haus_leser_lauf($fenster = 65)
{
    $fh = @fopen(ro_haus_leser_sperre(), 'ce');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $datei = ro_haus_quellen_datei();
    if (!ro_auto_braucht_leser()) {
        if (is_file($datei)) { @unlink($datei); }
        flock($fh, LOCK_UN);
        fclose($fh);
        return 'aus';
    }
    /* 1.1.33: mit Kalenderwahl dazu die vier Kalenderthemen; gewartet wird auch auf dessen Zaehler (FerienFeiertage zaehlt
     * je Minutenlauf, kommt also im Fenster von 65 s). */
    $mit_kal = ro_auto_braucht_kalender();
    $lesen = array(RO_HAUS_JEMAND, RO_HAUS_ZAEHLER);
    $warten = array(RO_HAUS_ZAEHLER);
    if ($mit_kal) {
        $lesen = array_merge($lesen, array(RO_KAL_DATUM, RO_KAL_FEIERTAG, RO_KAL_RUHETAG, RO_KAL_ZAEHLER));
        $warten[] = RO_KAL_ZAEHLER;
    }
    $erg = ro_haus_sitzung($lesen, $warten, $fenster);
    /* Bis zu 65 s am Broker: wurde die Automatik inzwischen abgeschaltet, wird die Ablage nicht wieder angelegt. */
    if (!ro_auto_braucht_leser()) {
        if (is_file($datei)) { @unlink($datei); }
        flock($fh, LOCK_UN);
        fclose($fh);
        return 'aus';
    }
    $c = ro_haus_merken(ro_haus_quellen(), $erg, time());
    if ($mit_kal) { $c = ro_kalender_merken($c, $erg, time()); } else { unset($c['kal']); }
    $c['sitzung'] = array('zeit' => time(), 'lage' => $erg['lage']);
    $lage = ro_anwesenheit_lage($c, time());
    ro_log_if_changed('haus_anwesenheit', 'Haus-Thema haus/anwesenheit: ' . $lage
        . ($lage === 'schweigt' || $lage === 'unbekannt' ? ' - die Automatik tut nichts' : ''));
    if ($erg['lage'] !== 'ok') {
        ro_log_if_changed('haus_sitzung', 'Haus-Themen lesen: Sitzung am Broker gescheitert (' . $erg['lage'] . ')');
    } else {
        ro_log_if_changed('haus_sitzung', 'Haus-Themen lesen: Sitzung am Broker in Ordnung');
    }
    ro_write_json($datei, $c, 0644);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $erg['lage'];
}

/* ---------------- Die Entscheidung (rein, ohne Datei, ohne Netz - bin/../vb_sr131_skripte prueft sie) ---------------- */

function ro_auto_merker_datei($n)
{
    return ro_datadir() . '/auto_' . (int) $n . '.json';
}

/** Merker je Roboter: tag (JJJJMMTT des letzten Automatikstarts), lauf (1 = eigene Reinigung laeuft), start (Zeit),
 *  gesehen (1 = Reinigung wirklich gesehen), heim_n/heim_ts (Heimschick-Versuche), fehl_n/fehl_ts/fehl_tag (gescheiterte
 *  Starts), grund (letzter Wartegrund). */
function ro_auto_merker($n)
{
    $m = json_decode(meld_merker_lesen(ro_auto_merker_datei($n)), true);
    return ro_auto_merker_form(is_array($m) ? $m : array());
}

function ro_auto_merker_form(array $m)
{
    return $m + array('tag' => '', 'lauf' => 0, 'start' => 0, 'gesehen' => 0, 'heim_n' => 0, 'heim_ts' => 0,
                      'fehl_n' => 0, 'fehl_ts' => 0, 'fehl_tag' => '', 'grund' => '', 'zahl' => '');
}

/**
 * Was tut die Automatik fuer EINEN Roboter in diesem Lauf?
 *   $a        Block 'auto' (ro_auto_einst())
 *   $ein      Schalter dieses Roboters
 *   $lage     da | weg | schweigt | unbekannt
 *   $weg_seit Zeitpunkt, seit dem "alle weg" ununterbrochen gilt (0 = nicht weg)
 *   $st       Zustand aus ro_state() (ok, code, batterie, fehler); gestartet wird nur aus der Station (code 0)
 *   $m        Merker (ro_auto_merker_form())
 * Rueckgabe array('aktion' => ''|start|heim, 'grund' => Kennung, 'zahl' => Zusatz fuer den Text, 'merker' => neuer Merker).
 * Der Rufer fuehrt die Aktion aus und traegt das Ergebnis mit ro_auto_ergebnis() ein.
 */
function ro_auto_entscheiden(array $a, $ein, $lage, $weg_seit, array $st, array $m, $jetzt, $kal = null)
{
    /* 1.1.33: $kal = Ergebnis von ro_kalender_lage() fuer die Kalenderwahl in $a['kalender'] (null = nicht gelesen). Ohne
     * Kalenderwahl wirkt er nicht; mit Kalenderwahl startet die Automatik nur bei gelesenem "heute nicht" (geschlossen). */
    $m = ro_auto_merker_form($m);
    $ok = isset($st['ok']) && (int) $st['ok'] === 1 && empty($st['verspaetet']);
    $code = isset($st['code']) ? (int) $st['code'] : 8;
    $raus = function ($aktion, $grund, $zahl, $m) {
        $m['grund'] = $grund;
        $m['zahl'] = (string) $zahl;
        return array('aktion' => $aktion, 'grund' => $grund, 'zahl' => (string) $zahl, 'merker' => $m);
    };

    /* 1. Eine eigene Reinigung verfolgen: erst wenn sie wirklich lief (Code 2 gesehen) und danach beendet ist (0/1/4) oder
     *    ein Fehler kam (9), ist sie vorbei. Wird sie binnen 10 Minuten nie gesehen, kam der Start nicht an. Nach 6 h
     *    gilt sie in jedem Fall als vorbei (Sicherheitsnetz - danach wird nichts mehr heimgeschickt). */
    if (!empty($m['lauf'])) {
        if ($ok && $code === 2) { $m['gesehen'] = 1; }
        $vorbei = '';
        if ($ok && !empty($m['gesehen']) && in_array($code, array(0, 1, 4, 9), true)) { $vorbei = 'LAUF_ENDE'; }
        elseif (empty($m['gesehen']) && $jetzt - (int) $m['start'] > 600) { $vorbei = 'LAUF_NIE'; }
        elseif ($jetzt - (int) $m['start'] > 21600 || (int) $m['start'] > $jetzt) { $vorbei = 'LAUF_ALT'; }
        if ($vorbei !== '') {
            $m['lauf'] = 0;
            $m['gesehen'] = 0;
            $m['heim_n'] = 0;
            $m['heim_ts'] = 0;
            return $raus('', $vorbei, '', $m);
        }
        /* 2. Heim: nur die eigene Reinigung, nur mit dem Schalter, nur wenn jemand LIVE da ist. Hoechstens drei
         *    Versuche, mindestens drei Minuten auseinander. */
        if (!empty($a['heim']) && $lage === 'da' && $ok && in_array($code, array(2, 3, 5), true)) {
            if ((int) $m['heim_n'] >= 3) { return $raus('', 'HEIM_AUFGEGEBEN', '', $m); }
            if ((int) $m['heim_ts'] > 0 && $jetzt - (int) $m['heim_ts'] < 180 && (int) $m['heim_ts'] <= $jetzt) {
                return $raus('', 'HEIM_GESCHICKT', '', $m);
            }
            return $raus('heim', 'HEIM', '', $m);
        }
        return $raus('', 'LAEUFT', '', $m);
    }

    /* 3. Start - alle Bedingungen, die erste unerfuellte ist der Grund. */
    if (!$ein) { return $raus('', 'AUS', '', $m); }
    if ($lage === 'schweigt') { return $raus('', 'SCHWEIGT', '', $m); }
    if ($lage === 'unbekannt') { return $raus('', 'UNBEKANNT', '', $m); }
    if ($lage === 'da') { return $raus('', 'DA', '', $m); }
    $tag = date('Ymd', $jetzt);
    if ((string) $m['tag'] === $tag) { return $raus('', 'HEUTE', '', $m); }
    if (isset($a['kalender']) && $a['kalender'] !== '') {     // 1.1.33
        $kl = is_array($kal) && isset($kal[0]) ? (string) $kal[0] : 'schweigt';
        if ($kl !== 'ok') { return $raus('', 'KALENDER_OFFEN', $kl, $m); }
        if ((int) $kal[1] === 1) { return $raus('', $a['kalender'] === 'feiertag' ? 'KALENDER_FEIERTAG' : 'KALENDER_RUHETAG', '', $m); }
    }
    $weg_seit = (int) $weg_seit;
    if ($weg_seit <= 0 || $weg_seit > $jetzt) { return $raus('', 'WEG_KURZ', 0, $m); }
    $weg_min = (int) floor(($jetzt - $weg_seit) / 60);
    if ($jetzt - $weg_seit < (int) $a['minuten'] * 60) { return $raus('', 'WEG_KURZ', $weg_min, $m); }
    if (!ro_auto_im_fenster($a['von'], $a['bis'], $jetzt)) { return $raus('', 'FENSTER', $a['von'] . '-' . $a['bis'], $m); }
    if (!$ok) { return $raus('', 'NICHT_ERREICHBAR', '', $m); }
    if ($code === 9 || (isset($st['fehler']) && (int) $st['fehler'] > 0)) { return $raus('', 'FEHLER', '', $m); }
    /* Nur aus der Station (Code 0, Entscheidung des Hausherrn 06.11.2026): "bereit" (1) ausserhalb der Station heisst
     * meist, dass der Roboter irgendwo stehen geblieben ist oder getragen wurde - dann startet die Automatik nicht. */
    if ($code !== 0) { return $raus('', 'NICHT_BEREIT', $code, $m); }
    $akku = isset($st['batterie']) ? (int) $st['batterie'] : -1;
    if ($akku < 0) { return $raus('', 'AKKU_UNBEKANNT', '', $m); }
    if ($akku < (int) $a['akku']) { return $raus('', 'AKKU', $akku, $m); }
    /* Gescheiterte Starts: hoechstens drei je Tag, mindestens fuenf Minuten auseinander. */
    if ((string) $m['fehl_tag'] === $tag) {
        if ((int) $m['fehl_n'] >= 3) { return $raus('', 'START_AUFGEGEBEN', '', $m); }
        if ((int) $m['fehl_ts'] <= $jetzt && $jetzt - (int) $m['fehl_ts'] < 300) { return $raus('', 'START_WARTET', '', $m); }
    }
    return $raus('start', 'START', $weg_min, $m);
}

/** Das Ergebnis einer ausgefuehrten Aktion in den Merker eintragen (rein). */
function ro_auto_ergebnis(array $m, $aktion, $ok, $jetzt)
{
    $m = ro_auto_merker_form($m);
    $tag = date('Ymd', $jetzt);
    if ($aktion === 'start') {
        if ($ok) {
            $m['tag'] = $tag;
            $m['lauf'] = 1;
            $m['start'] = (int) $jetzt;
            $m['gesehen'] = 0;
            $m['heim_n'] = 0;
            $m['heim_ts'] = 0;
            $m['fehl_n'] = 0;
            $m['fehl_tag'] = '';
        } else {
            if ((string) $m['fehl_tag'] !== $tag) { $m['fehl_n'] = 0; }
            $m['fehl_tag'] = $tag;
            $m['fehl_n'] = (int) $m['fehl_n'] + 1;
            $m['fehl_ts'] = (int) $jetzt;
        }
        $m['grund'] = $ok ? 'LAEUFT' : ((int) $m['fehl_n'] >= 3 ? 'START_AUFGEGEBEN' : 'START_WARTET');
    } elseif ($aktion === 'heim') {
        $m['heim_n'] = (int) $m['heim_n'] + 1;
        $m['heim_ts'] = (int) $jetzt;
        $m['grund'] = $ok ? 'HEIM_GESCHICKT' : ((int) $m['heim_n'] >= 3 ? 'HEIM_AUFGEGEBEN' : 'HEIM_WARTET');
    }
    $m['zahl'] = '';
    return $m;
}

/** "Alle weg seit": bleibt stehen, solange die Lage weg ist; jede andere Lage (auch Stille) setzt zurueck (rein). */
function ro_auto_weg_seit($lage, $alt_seit, $jetzt)
{
    if ($lage !== 'weg') { return 0; }
    $alt_seit = (int) $alt_seit;
    return ($alt_seit > 0 && $alt_seit <= $jetzt) ? $alt_seit : (int) $jetzt;
}

/* ---------------- Der Lauf (aus bin/cron.php, nach ro_events_check()) ---------------- */

/** Eine kurze Meldung ueber die vorhandenen Wege: Meldefenster und Text fuer Loxone/MQTT (ann_N, anntext_N), Ansage
 *  ueber die Warteliste - nur mit dem Haken "Automatik" unter Meldungen. Ins Protokoll immer. */
function ro_auto_melden($n, $text, $cfg)
{
    $n = (int) $n;
    if (empty($cfg['notify']['automatik'])) { return; }
    $tf = ro_tmpdir() . '/anntext_' . $n;
    $jf = ro_tmpdir() . '/annteile_' . $n . '.json';
    $teile = array();
    /* Kam in derselben Minute schon eine andere Meldung (ro_events_check()), wird angehaengt, nicht ueberschrieben. */
    if (is_file($tf) && is_file($jf) && time() - (int) @filemtime($tf) < 60) {
        $j = json_decode((string) @file_get_contents($jf), true);
        if (is_array($j) && isset($j['teile']) && is_array($j['teile'])
                && implode(' ', $j['teile']) === trim((string) @file_get_contents($tf))) {
            $teile = $j['teile'];
        }
    }
    $teile['automatik'] = $text;
    @touch(ro_tmpdir() . '/ann_' . $n);
    @file_put_contents($tf, implode(' ', $teile));
    ro_write_json($jf, array('teile' => $teile, 'ts' => time()));
    ro_log('Meldung: automatik (' . ansage_zeichen($text) . ' Zeichen)');
    if (!empty($cfg['notify']['audio']) || ro_meld_aktiv($cfg)) {     // 1.1.46: auch fuer die Meldung an SignalBot
        ro_ansage_token_pflegen($cfg);
        ro_ansage_legen(array(array('schluessel' => 'automatik|' . $n, 'text' => ro_t('MELDUNG.GRUSS') . ' ' . $text)));
    }
}

/**
 * Der Minutenlauf der Automatik: Lage aus haus_quellen.json, "weg seit" fortschreiben, je Roboter entscheiden und
 * ausfuehren. Rueckgabe: Nummer => Ergebnis der Entscheidung (fuer Pruefzwecke).
 */
function ro_auto_lauf(array $zustaende, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $cfg = ro_config();
    $a = ro_auto_einst(isset($cfg['auto']) ? $cfg['auto'] : null);
    $robots = ro_robots_aus($cfg);
    $bedarf = false;
    foreach (array_keys($robots) as $n) {
        if (ro_auto_ein($a, $n) || !empty(ro_auto_merker($n)['lauf'])) { $bedarf = true; }
    }
    $wf = ro_tmpdir() . '/auto_anwesenheit.json';
    if (!$bedarf) {
        if (is_file($wf)) { @unlink($wf); }
        return array();
    }
    $hq = ro_haus_quellen();
    $lage = ro_anwesenheit_lage($hq, $jetzt);
    $kal = $a['kalender'] !== '' ? ro_kalender_lage($hq, $a['kalender'], $jetzt) : null;     // 1.1.33
    $w = is_file($wf) ? json_decode((string) @file_get_contents($wf), true) : null;
    $weg_seit = ro_auto_weg_seit($lage, is_array($w) && isset($w['weg_seit']) ? $w['weg_seit'] : 0, $jetzt);
    ro_write_json($wf, array('lage' => $lage, 'weg_seit' => $weg_seit, 'ts' => $jetzt));

    $aus = array();
    foreach ($robots as $n => $r) {
        $m = ro_auto_merker($n);
        $ein = ro_auto_ein($a, $n);
        if (!$ein && empty($m['lauf'])) {
            if (is_file(ro_auto_merker_datei($n)) && $m['grund'] !== 'AUS') {
                $m['grund'] = 'AUS';
                meld_merker_schreiben(ro_auto_merker_datei($n), (string) json_encode($m));
            }
            continue;
        }
        $st = isset($zustaende[$n]) && is_array($zustaende[$n]) ? $zustaende[$n] : array('ok' => 0);
        $e = ro_auto_entscheiden($a, $ein, $lage, $weg_seit, $st, $m, $jetzt, $kal);
        $m = $e['merker'];
        if ($e['aktion'] !== '') {
            /* 1.1.33: mit eingetragenen Raeumen startet die Automatik ueber segments statt start (ganze Wohnung). */
            $raeume = ($e['aktion'] === 'start' && isset($a['raeume'][(string) (int) $n])) ? $a['raeume'][(string) (int) $n] : '';
            $erg = $raeume !== '' ? ro_befehl_ausfuehren('segments', $n, $raeume, 'auto') : ro_befehl_ausfuehren($e['aktion'], $n, '', 'auto');
            $ok = !empty($erg['ok']);
            $m = ro_auto_ergebnis($m, $e['aktion'], $ok, $jetzt);
            if ($e['aktion'] === 'start') {
                ro_log('Automatik: ' . $r['name'] . ' - Start' . ($raeume !== '' ? ' (Raeume ' . $raeume . ')' : '')
                    . ', weil alle seit ' . (int) $e['zahl'] . ' min weg sind (Akku '
                    . (int) $st['batterie'] . ' %, Fenster ' . $a['von'] . '-' . $a['bis'] . ') -> '
                    . ($ok ? 'angenommen' : 'NICHT angenommen, Versuch ' . (int) $m['fehl_n'] . ' von 3'));
                if ($ok) { ro_auto_melden($n, sprintf(ro_t('MELDUNG.AUTO_START'), $r['name']), $cfg); }
            } else {
                ro_log('Automatik: ' . $r['name'] . ' - zur Station, weil jemand heimgekommen ist -> '
                    . ($ok ? 'angenommen' : 'NICHT angenommen') . ' (Versuch ' . (int) $m['heim_n'] . ' von 3)');
                if ($ok) { ro_auto_melden($n, sprintf(ro_t('MELDUNG.AUTO_HEIM'), $r['name']), $cfg); }
            }
        } elseif (in_array($e['grund'], array('LAUF_ENDE', 'LAUF_NIE', 'LAUF_ALT'), true)) {
            ro_log('Automatik: ' . $r['name'] . ' - ' . ro_auto_grund_text($e['grund'], $e['zahl']));     // einmal je Lauf
        } elseif (in_array($e['grund'], array('HEIM_AUFGEGEBEN', 'START_AUFGEGEBEN'), true)) {
            ro_log_if_changed('auto_' . $n, date('d.m.', $jetzt) . ' ' . $r['name'] . ' - ' . ro_auto_grund_text($e['grund'], $e['zahl']));
        }
        meld_merker_schreiben(ro_auto_merker_datei($n), (string) json_encode($m));
        $aus[$n] = $e;
    }
    return $aus;
}

/** Der Wartegrund als Satz (Reiter Test, Protokoll). */
function ro_auto_grund_text($grund, $zahl = '')
{
    $s = ro_t('AUTO.G_' . $grund);
    if ($grund === 'NICHT_BEREIT' && is_numeric($zahl)) { $zahl = ro_state_text((int) $zahl, 1); }
    if ($grund === 'KALENDER_OFFEN' && in_array($zahl, array('schweigt', 'anderer_tag', 'unbekannt'), true)) {     // 1.1.33
        $zahl = ro_t('AUTO.KL_' . strtoupper($zahl));
    }
    return strpos($s, '%s') !== false ? sprintf($s, (string) $zahl) : $s;
}

/** Zeilen fuer ro_selbsttest(): die Anwesenheit (immer) und je Roboter mit Automatik ihr Stand. */
function ro_auto_pruefzeilen($cfg, $add)
{
    $a = ro_auto_einst(isset($cfg['auto']) ? $cfg['auto'] : null);
    $robots = ro_robots_aus($cfg);
    $jetzt = time();
    $bedarf = ro_auto_braucht_leser($cfg);
    $c = ro_haus_quellen();
    if (!$bedarf) {
        $add('AUTO.PRUEF_ANWESENHEIT', 2, ro_t('AUTO.A_NICHT_GELESEN'));
    } else {
        $lage = ro_anwesenheit_lage($c, $jetzt);
        $seit = isset($c['seit']) ? (int) $c['seit'] : 0;
        $zuletzt = $seit > 0 ? date('H:i:s', $seit) : '';
        $wort = ro_t('AUTO.L_' . strtoupper($lage));
        if ($lage === 'weg') {
            $w = @json_decode((string) @file_get_contents(ro_tmpdir() . '/auto_anwesenheit.json'), true);
            if (is_array($w) && !empty($w['weg_seit']) && (int) $w['weg_seit'] <= $jetzt) {
                $wort .= ' ' . sprintf(ro_t('AUTO.L_WEG_SEIT'), (int) floor(($jetzt - (int) $w['weg_seit']) / 60));
            }
        }
        $text = $zuletzt !== '' ? sprintf(ro_t('AUTO.A_EMPFANGEN'), $wort, $zuletzt) : sprintf(ro_t('AUTO.A_NIE'), $wort);
        $s = isset($c['sitzung']) && is_array($c['sitzung']) ? $c['sitzung'] : array();
        if (isset($s['lage']) && $s['lage'] !== 'ok') { $text .= ' ' . sprintf(ro_t('AUTO.A_SITZUNG'), (string) $s['lage']); }
        $add('AUTO.PRUEF_ANWESENHEIT', ($lage === 'da' || $lage === 'weg') ? 1 : 0, $text);
        /* 1.1.33: mit Kalenderwahl die Zeile "Kalender empfangen" - ok nur mit frischem Zaehler und datum = heute. */
        if ($a['kalender'] !== '') {
            list($kl, $kw) = ro_kalender_lage($c, $a['kalender'], $jetzt);
            $add('AUTO.PRUEF_KALENDER', $kl === 'ok' ? 1 : 0, $kl === 'ok'
                ? sprintf(ro_t('AUTO.K_HEUTE'), ro_t('AUTO.K_' . strtoupper($a['kalender'])), ro_t($kw === 1 ? 'WORT.JA' : 'WORT.NEIN'))
                : ro_t('AUTO.KL_' . strtoupper($kl)));
        }
    }
    foreach ($robots as $n => $r) {
        $m = ro_auto_merker($n);
        if (!ro_auto_ein($a, $n) && empty($m['lauf'])) { continue; }
        $g = (string) $m['grund'];
        $text = $r['name'] . ': ' . ($g === '' ? ro_t('AUTO.G_NOCH_NICHT') : ro_auto_grund_text($g, $m['zahl']));
        if ((string) $m['tag'] !== '') {
            $text .= ' ' . sprintf(ro_t('AUTO.A_LETZTER_START'), substr($m['tag'], 6, 2) . '.' . substr($m['tag'], 4, 2) . '.'
                . ((int) $m['start'] > 0 ? ' ' . date('H:i', (int) $m['start']) : ''));
        }
        $add('AUTO.PRUEF_ROBOTER', in_array($g, array('START_AUFGEGEBEN', 'HEIM_AUFGEGEBEN', 'NICHT_ERREICHBAR', 'FEHLER'), true) ? 0 : 2, $text);
    }
}

/**
 * 1.1.46 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab; ein schon gespeichertes bleibt in Betrieb und ist hier rot, grau bei ausgeschaltetem MQTT.
 * Liste und Pruefung aus dem gemeinsamen Modul haus_bereiche.php. Rueckgabe array(stand, html).
 */
function ro_pruef_praefix_haus($cfg)
{
    $p = ro_mqtt_thema_saeubern(isset($cfg['mqtt_topic']) ? $cfg['mqtt_topic'] : '');
    $b = hb_bereich($p);
    if ($b !== '') {
        if (!(!empty($cfg['mqtt_enabled']))) {
            return array(-1, sprintf(ro_t('HAUSBEREICH.A_AUS'), strval($p), strval($b)));
        }
        return array(0, sprintf(ro_t('HAUSBEREICH.A_NEIN'), strval($p), strval($b)));
    }
    return array(1, sprintf(ro_t('HAUSBEREICH.A_JA'), strval($p)));
}

/**
 * 1.1.46: einmal je Aenderung eine Protokollzeile, solange das Praefix auf einen gemeinsamen Bereich faellt; der
 * Versand bleibt, wie er ist. Gemerkt in praefix_haus_gemeldet.txt im Datenordner. Rueckgabe der Bereich oder ''.
 */
function ro_praefix_haus_melden($cfg, $merk = null)
{
    $p = ro_mqtt_thema_saeubern(isset($cfg['mqtt_topic']) ? $cfg['mqtt_topic'] : '');
    if ($merk === null) {
        $merk = ro_paths()['datadir'] . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        ro_log(hb_logtext($p, $b));
    }
    return $b;
}

if (!function_exists('ro_meld_block')) {

/* ---------------- Statusmeldungen an SignalBot (1.1.46, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23./24.11.2026: dieselben Anlaesse wie die Ansage, eigener Haken je
 * Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Die Erkennung laeuft auch ohne Ausgabeart, wenn eine Meldung
 * eingeschaltet ist (ro_meld_aktiv()), und legt einen Anlass hin, wenn Ansage ODER Meldung ihn will
 * (ro_meld_will()); der Sender trennt die Wege wieder (ro_meld_nur_ansage()).
 */

/** Die meldbaren Anlaesse: Name => Beschriftung (dieselben wie die Ansage). */
function ro_meld_anlaesse()
{
    return array('fertig' => ro_t('EINST.N_FERTIG'), 'fehler' => ro_t('EINST.N_FEHLER'), 'material' => ro_t('EINST.N_MATERIAL'), 'ereignis' => ro_t('EINST.N_EREIGNIS'), 'automatik' => ro_t('AUTO.N_AUTOMATIK'));
}

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function ro_meld_haken_vorgabe()
{
    return array('fertig' => 1, 'fehler' => 1, 'material' => 1, 'ereignis' => 1, 'automatik' => 1);
}

/** Ist der Haken dieses Anlasses fuer die ANSAGE gesetzt? */
function ro_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    return in_array((string) $a, array('fertig', 'fehler', 'material', 'ereignis', 'automatik'), true) && is_array($cfg)
        && isset($cfg['notify']) && is_array($cfg['notify']) && !empty($cfg['notify']['audio'])
        && ansage_hoerbar(ro_tts($cfg), ro_ansage_regeln($cfg), ro_ansage_k());
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function ro_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    list($b) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, ro_meld_anlaesse(), ro_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function ro_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    list(, $f) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, ro_meld_anlaesse(), ro_meld_haken_vorgabe());
    return $f;
}

/** Ist irgendein Anlass zur Meldung eingeschaltet? Dann laeuft die Erkennung auch ohne Ausgabeart. */
function ro_meld_aktiv($cfg = null)
{
    return meld_irgendein_an(ro_meld_block($cfg));
}

/** Will die Ansage ODER die Meldung diesen Anlass? */
function ro_meld_will($a, $cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    return ro_ansage_anlass_sprache($a, $cfg) || meld_anlass_an(ro_meld_block($cfg), (string) $a);
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function ro_meld_k()
{
    return (function () { $p = ro_paths(); $d = isset($p['datadir']) ? (string) $p['datadir'] : ''; return array('plugin' => isset($p['plugin']) ? (string) $p['plugin'] : basename($d), 'ordner' => ($d !== '' && @is_dir($d)) ? $d : ro_tmpdir()) + ro_ansage_k(); })();
}

/** Fuer die Ansage nur Eintraege, deren Ansage-Haken gesetzt ist; ein Eintrag ohne bekannten Anlass bleibt wie bisher. */
function ro_meld_nur_ansage(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $anl = ro_meld_anlaesse();
    $aus = array();
    foreach ($l as $e) {
        if (is_array($e) && array_key_exists(meld_anlass_von($e), $anl) && !ro_ansage_anlass_sprache(meld_anlass_von($e), $cfg)) { continue; }
        $aus[] = $e;
    }
    return $aus;
}

/** Fiel eine Stoerung in die Sperre und haelt sie an: die Wege, auf denen sie jetzt noch einmal zu legen ist (meld_nachholen()). */
function ro_meld_nachholen($s, $stand, $jetzt)
{
    if (!function_exists('meld_nachholen')) { return ''; }
    $d = ro_datadir();
    return meld_nachholen($s, $stand, $jetzt, $d, function () use ($d, $s) {
        $c = ro_config();
        $a = strtok($s, '|');
        return array('block' => ro_meld_block($c), 'm' => ro_meld_block($c)['sperre_min'], 'a' => ro_ansage_regeln($c)['sperre_min'], 'ordner' => $d,
            'ansage' => ro_ansage_anlass_sprache($a, $c));
    });
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function ro_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $b = ro_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, ro_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        ro_log(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function ro_meld_test()
{
    $r = meld_testmeldung(ro_meld_k());
    ro_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}

/** Der Block im Einstellungsformular (unter den Ansage-Regeln, im selben Formular), mit Lage und Knopf. */
function ro_meld_form_html($cfg = null)
{
    if ($cfg === null) { $cfg = ro_config(); }
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $k = ro_meld_k();
    $o = array();
    /* 1.1.46: unsichtbarer Doppel des Speicherknopfs VOR dem Knopf Testmeldung - die Eingabetaste in einem Textfeld
     * loest den ersten Absendeknopf des Formulars aus; sie soll speichern wie bisher, nicht die Testmeldung senden. */
    $o[] = '<button data-role="none" type="submit" tabindex="-1" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden"></button>';
    $o[] = '<h3>' . $e(meld_t('TITEL', $k)) . '</h3>';
    $o[] = meld_formular_html(ro_meld_block($cfg), ro_meld_anlaesse(), array(), $k);
    list(, $lage) = meld_pruefzeile(ro_meld_block($cfg), ro_meld_bean($cfg), $k);
    $o[] = '<div class="sm-hilfe">' . $e(meld_t('F_TEST', $k) . ' ' . $lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">'
         . $e(meld_t('K_TEST', $k)) . '</button></div>';
    return implode("\n", $o) . "\n";
}
}
