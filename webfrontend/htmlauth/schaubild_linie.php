<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('ro_config')) {
    $ro_sb = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $ro_sb . '/robo_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('ro_schaubild')) {

function ro_schaubild_datei($name)
{
    $d = json_decode((string) @file_get_contents(ro_paths()['tmp'] . '/' . $name . '.json'), true);
    return is_array($d) ? $d : array();
}

/** Raeume eines Roboters, die der Reiter Test zuletzt gelesen hat: Kennung => Name. */
function ro_schaubild_raeume($nr)
{
    $aus = array();
    foreach (ro_schaubild_datei('segments_' . $nr) as $id => $name) {
        if (is_string($name) && preg_match('/^[A-Za-z0-9_\-]{1,20}\z/', (string) $id) === 1) { $aus[(string) $id] = $name; }
    }
    return $aus;
}

function ro_schaubild_stufen($art)
{
    $w = array('fan' => array('off', 'min', 'low', 'medium', 'high', 'max', 'turbo'), 'wasser' => array('off', 'min', 'low', 'medium', 'high', 'max'), 'modus' => array('vacuum', 'mop', 'vacuum_and_mop', 'vacuum_then_mop'));
    $texte = explode(',', ro_t($art === 'modus' ? 'BILD.MODI' : 'BILD.STUFEN'));
    $aus = array();
    foreach ($w[$art] as $i => $k) { $aus[$k] = isset($texte[$i]) ? $texte[$i] : $k; }
    return $aus;
}

function ro_schaubild()
{
    $L = ro_schaubild_linie();
    $c = ro_config(false);
    $alle = ro_robots_aus($c);
    $prozent = ro_verbrauch_prozentfelder();
    $stand = null;
    $karten = array();
    $regler = array();
    $prozente = array();
    $stunden = array();
    foreach ($alle as $nr => $m) {
        $stunden[$nr] = array();
        $s = ro_schaubild_datei('state_' . $nr);
        $da = !empty($s['ok']);
        if (isset($s['ts'])) { $stand = $stand === null ? (int) $s['ts'] : min($stand, (int) $s['ts']); }
        $z = function ($k) use ($s) { return isset($s[$k]) && is_numeric($s[$k]) && $s[$k] >= 0 ? (float) $s[$k] : null; };
        $code = $da ? (int) $s['code'] : 8;
        $k = array('name' => $m['name'], 'text' => $s ? (string) $s['text'] : ro_t('BILD.NOCH_NICHTS'), 'werte' => array(), 'regler' => array(),
            'lage' => !$da ? 'weg' : ($code === 9 ? 'fehler' : (!empty($s['material_warn']) || !empty($s['event']) ? 'warn' : (in_array($code, array(2, 4, 5), true) ? 'an' : 'aus'))));
        if ($da && $z('batterie') !== null) {
            $k['anteil'] = $z('batterie');
            $k['anteil_text'] = sprintf(ro_t(!empty($s['laedt']) ? 'BILD.AKKU_LAEDT' : 'BILD.AKKU'), schaubild_mit($z('batterie'), array('einheit' => '%'), $L));
        }
        if ($z('flaeche') !== null && $z('dauer') !== null) { $k['werte'][] = array(ro_t('BILD.REINIGUNG'), schaubild_mit($z('flaeche'), array('einheit' => 'm²'), $L) . ', ' . schaubild_dauer(60 * $z('dauer'), $L)); }
        if ($z('letzte') > 0) { $k['werte'][] = array(ro_t('BILD.LETZTE'), date('d.m. H:i', (int) $s['letzte'])); }
        if ($code === 9 && !empty($s['fehlertext'])) { $k['werte'][] = array(ro_t('BILD.FEHLER'), (string) $s['fehlertext']); }
        if (!empty($s['event']) && !empty($s['evtext'])) { $k['werte'][] = array(ro_t('BILD.EREIGNIS'), (string) $s['evtext']); }
        foreach (ro_meldung_teile() as $t) {
            if ($z($t) === null) { continue; }
            $n = ro_t('MELDUNG.TEIL_' . strtoupper($t));
            if (in_array($t, $prozent, true)) { $prozente[] = array('name' => $n, 'text' => count($alle) > 1 ? $m['name'] . ', ' . $n : $n, 'wert' => $z($t)); }
            else { $stunden[$nr][] = array('name' => $n, 'wert' => $z($t)); }
        }
        $raeume = $m['typ'] === 'miot' ? array() : ro_schaubild_raeume($nr);
        if ($m['typ'] !== 'miot' && !$raeume) { $k['werte'][] = array(ro_t('BILD.RAEUME'), ro_t('BILD.RAEUME_FEHLEN')); }
        $namen = !$da ? array('start', 'stop', 'home') : ($code === 2 ? array('pause', 'home') : ($code === 4 || $code === 5 ? array('stop') : ($code === 0 ? array('start') : array('start', 'home'))));
        if ($raeume && $code !== 2) { $namen[] = 'segments'; }
        if (count($alle) === 1) {
            foreach (array('fan' => 'saugstufe', 'wasser' => 'wasserstufe', 'modus' => 'modus') as $b => $f) { if ($z($f) !== null) { $namen[] = $b; } }
            $namen[] = 'locate';
        }
        foreach (count($regler) + count($namen) > 12 ? array() : $namen as $b) {
            $r = array('id' => $b . '_' . $nr, 'name' => ro_t('BILD.R_' . strtoupper($b)), 'befehl' => ($nr > 1 ? '{nr}/' : '') . $b, 'rueckmeldung' => false);
            if ($b === 'segments') { $r['werte'] = $raeume; $r['hilfe'] = ro_t('BILD.H_SEGMENTS'); }
            if (in_array($b, array('fan', 'wasser', 'modus'), true)) {
                $r['werte'] = ro_schaubild_stufen($b);
                $r['rueckmeldung'] = true;
                $i = (int) $z($b === 'fan' ? 'saugstufe' : ($b === 'wasser' ? 'wasserstufe' : 'modus')) - ($b === 'modus' ? 1 : 0);
                $r['wert'] = isset(array_keys($r['werte'])[$i]) ? array_keys($r['werte'])[$i] : null;
            }
            if ($b !== 'locate') { $r['gefahr'] = true; $r['frage'] = sprintf(ro_t('BILD.F_BEFEHL'), $m['name']); }
            if ($nr > 1) { $r['teile'] = array('nr' => (string) $nr); }
            if (trim((string) $c['aktionstoken']) !== '') {
                $w = array('cmd' => $b, 'token' => (string) $c['aktionstoken']) + ($nr > 1 ? array('dev' => $nr) : array());
                $r['http'] = 'http://' . ro_host() . ro_endpunkt_pfad($w) . (isset($r['werte']) ? '&p={w}' : '');
            }
            $regler[] = $r;
            $k['regler'][] = $r['id'];
        }
        $karten[] = $k;
    }
    $teile = array(array('art' => 'karten', 'id' => 'roboter', 'titel' => ro_t('BILD.T_ROBOTER'), 'karten' => $karten, 'leer' => ro_t('BILD.LEER')));
    $bild = function ($id, $titel, $einheit, array $balken, $grenze, $leer) use ($c) {
        return array('art' => 'balken', 'id' => $id, 'titel' => $titel, 'text' => ro_t('BILD.X_TEILE'), 'einheit' => $einheit, 'min' => 0, 'balken' => $balken, 'leer' => ro_t($leer),
            'linien' => array(array('name' => ro_t('BILD.WARNGRENZE'), 'wert' => (int) $c[$grenze], 'art' => 'warn', 'regler' => $grenze, 'zaehlen' => 'ueber')));
    };
    foreach ($alle as $nr => $m) { $teile[] = $bild('stunden_' . $nr, ro_t('BILD.T_STUNDEN') . (count($alle) > 1 ? ': ' . $m['name'] : ''), 'h', $stunden[$nr], 'warn_hours', 'BILD.LEER_TEILE'); }
    if ($alle) { $teile[] = $bild('station', ro_t('BILD.T_PROZENT'), '%', $prozente, 'warn_prozent', 'BILD.LEER_STATION'); }
    foreach (array('warn_hours' => array('STUNDEN', 200, 'h', array_filter($stunden)), 'warn_prozent' => array('PROZENT', 100, '%', $prozente)) as $g => $x) {
        if ($x[3]) { $regler[] = array('id' => $g, 'name' => ro_t('BILD.R_' . $x[0]), 'einstellung' => true, 'art' => 'ganz', 'min' => 0, 'max' => max($x[1], (int) $c[$g]), 'einheit' => $x[2], 'wert' => (int) $c[$g], 'hilfe' => ro_t('BILD.H_WARN')); }
    }
    return array('stand' => $stand, 'alt_ab' => max(300, 3 * (int) $c['cache_sec']), 'teile' => $teile, 'regler' => $regler);
}

function ro_schaubild_speichern($block)
{
    $c = ro_config(false);
    $c['schaubild'] = $block;
    return ro_config_speichern($c, true, false) ? true : ro_t('BILD.F_SPEICHERN');
}

function ro_schaubild_einstellen($id, $wert)
{
    if (!in_array($id, array('warn_hours', 'warn_prozent'), true)) { return ro_t('BILD.F_SPEICHERN'); }
    $g = ro_wert_pruefen($id, $wert);
    if ($g !== '') { return $g; }
    $c = ro_config(false);
    $c[$id] = (int) $wert;
    return ro_config_speichern($c, true, false) ? true : ro_t('BILD.F_SPEICHERN');
}

function ro_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'ro_t',
        'titel' => 'Saugroboter',
        'bild' => 'ro_schaubild',
        'cfg' => function () { return ro_config(false); },
        'speichern' => 'ro_schaubild_speichern',
        'einstellen' => 'ro_schaubild_einstellen',
        'befehle' => function () {
            $f = ro_bin_dir() . '/befehle_zuordnung.php';
            if (!is_file($f)) { return array(); }
            $z = require $f;
            $raeume = array('segments' => ro_schaubild_raeume(1), '{nr}/segments' => array());
            for ($i = 2; $i <= RO_ROBOTER_MAX; $i++) { $raeume['{nr}/segments'] += ro_schaubild_raeume($i); }
            foreach ($z['befehle'] as $b => $x) {
                if (isset($raeume[$b])) { $z['befehle'][$b]['art'] = 'auswahl'; $z['befehle'][$b]['werte'] = array_map('strval', array_keys($raeume[$b])); }
                $z['befehle'][$b]['tun'] = function ($w, $t) use ($b, $x) {
                    return ro_befehl_quittung(ro_befehl_ausfuehren(basename($b), isset($t['nr']) ? (int) $t['nr'] : 1, $x['art'] === 'puls' ? '' : (string) $w, 'http'));
                };
            }
            return $z;
        },
    );
    return $L;
}

}
return ro_schaubild_linie();
