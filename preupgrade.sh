#!/bin/bash
# Saugroboter (Valetudo) - preupgrade
# command <TEMPFILE> <NAME> <FOLDER> <VERSION> <BASEFOLDER> <TEMPFOLDER>
#
# WARUM HIER UND NICHT SPAETER
# Der Installer raeumt unmittelbar nach diesem Skript auf:
#   preupgrade -> rm -rf config/plugins/<ordner>/ und data/plugins/<ordner>/
#              -> config/* aus dem Archiv kopieren -> postinstall -> postupgrade
# Wer eine Konfiguration ueber das Upgrade retten will, muss das VOR dem
# Loeschen tun.
#
# WAS AN $1 BIS 1.0.14 FALSCH WAR
# Beide Upgrade-Skripte benutzten "$1" als Zielordner. Gemessen am Quelltext
# von sbin/plugininstall.pl ruft der Installer aber
#   cd "$tempfolder" && "$script" "$tempfile" "$pname" "$pfolder" \
#                                 "$pversion" "$lbhomedir" "$tempfolder"
# $1 ist also $tempfile - eine zehnstellige ZUFALLSKENNUNG, kein Verzeichnis.
# Der absolute Arbeitsordner steht im SECHSTEN Argument. Dass es trotzdem
# gutging, haengt allein daran, dass beide Skripte mit demselben
# Arbeitsverzeichnis und derselben Kennung laufen - eine Wette, keine Zusage.

# [upgrade_daten] Argumente des Installers festhalten - unten sichert der gemeinsame Baustein
# [upgrade_daten] upgrade_daten.sh (neben diesem Skript) den ganzen Datenordner.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] || { echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - das Paket ist unvollstaendig, nichts angefasst."; exit 2; }
# [upgrade_daten] Einstellungen und Dienstmerker festhalten; nach einem abgebrochenen Update zuerst dessen Stand herstellen.
. "$(dirname "$0")/upgrade_daten.sh" && upgrade_daten_anfang "$UPGD_ORDNER" "$UPGD_WURZEL" "$(dirname "$0")"

ARGV1=$1
ARGV3=$3
ARGV5=$5
ARGV6=$6
PFOLDER="${ARGV3:-saugrobo}"
BASE="${ARGV5:-$LBHOMEDIR}"
# Bis 1.1.9 stand hier nur die Zeile darueber, ohne jede Pruefung: ohne
# fuenftes Argument und ohne LBHOMEDIR wurde aus /config/plugins/... ab der
# Laufwerkswurzel gelesen und "//data" angelegt, Rueckgabe 0 (in WSL
# gemessen, Pruefung-Saugroboter-Valetudo-1.1.10, Faelle H10 und C13).
# Die Wurzel: $5 (vom Installer) oder $LBHOMEDIR, wenn dort config/plugins
# und data/plugins liegen - sonst vom eigenen Ablageort AUFWAERTS SUCHEN, bis
# ein Verzeichnis config/plugins, data/plugins UND config/system/general.json
# traegt. Keine feste Ebenenzahl und kein fest verdrahteter Systempfad danach.
# general.json ist die Bedingung aus dem Raumklima-Vorfall (Regeln/06): ein
# LoxBerry hat die Datei immer, ein Pruefstandsrest nie. Findet sich nichts,
# wird GEWARNT statt vollzogen. Bauart AWM-Abfuhr 1.4.13; gemessen in WSL,
# Pruefung-Saugroboter-Valetudo-1.1.10 (Faelle H und C).
ro_wurzel_suchen() {
    ro_v=$(cd "$1" 2>/dev/null && pwd -P) || return 1
    ro_i=0
    while [ -n "$ro_v" ] && [ "$ro_v" != "/" ] && [ "$ro_i" -lt 8 ]; do
        if [ -d "$ro_v/config/plugins" ] && [ -d "$ro_v/data/plugins" ] \
           && [ -f "$ro_v/config/system/general.json" ]; then
            echo "$ro_v"
            return 0
        fi
        ro_v=$(dirname "$ro_v")
        ro_i=$((ro_i + 1))
    done
    return 1
}
if [ -z "$BASE" ] || [ ! -d "$BASE/config/plugins" ] || [ ! -d "$BASE/data/plugins" ] \
   || [ ! -f "$BASE/config/system/general.json" ]; then     # 1.1.33/1.1.34: wie preinstall.sh (Regeln/06)
    BASE=$(ro_wurzel_suchen "$(dirname "$(readlink -f "$0")")") || BASE=""
fi
if [ -z "$BASE" ]; then
    echo "<WARNING> Es wurde kein LoxBerry-Wurzelverzeichnis gefunden: weder als"
    echo "<WARNING> fuenftes Argument noch in \$LBHOMEDIR, und oberhalb von"
    echo "<WARNING> $(dirname "$(readlink -f "$0")") traegt kein Verzeichnis"
    echo "<WARNING> config/plugins, data/plugins und config/system/general.json."
    echo "<WARNING> Es wurde nichts gesichert."
    exit 2
fi

# ---------- I1: Marke "Aktualisierung laeuft" - als Erstes ----------
# Entscheidung 1 (29.09.2026): preinstall.sh und postinstall.sh erkennen eine
# Aktualisierung allein an dieser Marke, ohne Altersvergleich; postupgrade.sh
# raeumt sie ab. Sie liegt NEBEN dem Datenordner, weil purge_installation den
# Ordner selbst loescht. Laesst sie sich nicht anlegen, hielte preinstall.sh
# das Update fuer eine Neuinstallation und legte die Zweitschrift beiseite -
# deshalb Abbruch mit rc 2, VOR purge_installation (Bauform Abfahrtsassistent
# 1.6.19).
case "$PFOLDER" in
    ''|*/*|*..*) echo "<FAIL> Unzulaessiger Ordnername '$PFOLDER'."; exit 2 ;;
esac
MARKE="$BASE/data/plugins/$PFOLDER.upgrade_laeuft"
# In geschweiften Klammern: sonst schreibt die Schale ihre eigene Meldung
# ("cannot create ...") am 2>/dev/null vorbei ins Protokoll.
{ date +%s > "$MARKE"; } 2>/dev/null
if ! grep -qx '[0-9][0-9]*' "$MARKE" 2>/dev/null; then
    echo "<FAIL> Die Marke $MARKE liess sich nicht anlegen."
    echo "<FAIL> Ohne sie hielte die Installation dieses Update fuer eine Neuinstallation und legte"
    echo "<FAIL> die Einstellungen beiseite. Die Aktualisierung wird abgebrochen; die bisherige"
    echo "<FAIL> Fassung bleibt unveraendert installiert."
    exit 2
fi

# Gruppe 2 (1.1.22): die Befehlsbruecke anhalten, bevor der Installer bin/ und data/ austauscht (Regeln/06,
# vb_g1_bruecke_bericht.md Abschnitt 6). Nach der Marke: der Minutentakt startet sie in der Luecke nicht neu.
# postupgrade.sh startet sie danach, wenn der Haken an ist (ein Sollmerker ist nicht noetig).
BBSH="$BASE/bin/plugins/$PFOLDER/befehlsbruecke.sh"
if [ -f "$BBSH" ]; then
    if timeout 40 bash "$BBSH" stop >/dev/null 2>&1; then
        echo "<OK> Befehlsbruecke fuer das Update angehalten."
    else
        echo "<WARNING> Die Befehlsbruecke liess sich nicht anhalten - der Installer tauscht sie trotzdem aus."
    fi
fi

# Erste Wahl: das sechste Argument. Rueckfall: der alte Weg, damit ein
# aelterer Installer nichts verliert.
TMPDIR="$ARGV6"
if [ -z "$TMPDIR" ] || [ ! -d "$TMPDIR" ]; then
    TMPDIR="$PWD/$ARGV1"
fi
[ -n "$TMPDIR" ] || { echo "<FAIL> Kein Arbeitsordner - nichts gesichert, die Aktualisierung wird abgebrochen."; rm -f "$MARKE" 2>/dev/null; exit 2; }
# ---------- Update-Schutz (05.11.2026, Bauart Govee 0.9.34) ----------
# plugininstall.pl bricht nur bei Rueckgabewert >1 vor purge_installation ab. Die Kopie entsteht als <Ziel>.neu.<pid>, traegt 0600,
# BEVOR Inhalt hineinkommt, wird mit cmp verglichen und erst dann per mv an ihren Platz gestellt: eine heile Sicherung bleibt heil.
ZS_FEHL=""
zs_hinlegen() {   # $1 Quelle, $2 Ziel
    [ -d "$2" ] && return 1
    zs_neu="$2.neu.$$"
    rm -f "$zs_neu" 2>/dev/null
    if { : > "$zs_neu"; } 2>/dev/null && chmod 600 "$zs_neu" 2>/dev/null \
       && cp "$1" "$zs_neu" 2>/dev/null && cmp -s "$1" "$zs_neu" \
       && mv -f "$zs_neu" "$2" 2>/dev/null; then
        return 0
    fi
    rm -f "$zs_neu" 2>/dev/null
    return 1
}
zs_sichere() {   # $1 Quelle, $2 Ziel: fehlt die Datei oder ist sie leer, ist ein Fehlschlag keiner
    [ -f "$1" ] || return 0
    zs_hinlegen "$1" "$2" && return 0
    [ -s "$1" ] || return 1
    echo "<WARNING> $(basename "$1") liess sich nicht sichern ($2)."
    ZS_FEHL="$ZS_FEHL $(basename "$1")"
    return 1
}
zs_schluss() {   # Fehlschlag gesammelt: Marke weg, Abbruch vor purge_installation
    [ -n "$ZS_FEHL" ] || return 0
    echo "<FAIL> Nicht gesichert:$ZS_FEHL - die Aktualisierung wird abgebrochen, damit der Purge die Originale nicht loescht."
    echo "<FAIL> Die bisherige Fassung bleibt installiert. Bitte Platz und Rechte unter config/plugins und data/plugins pruefen."
    rm -f "$MARKE" 2>/dev/null
    exit 2
}
mkdir -p "$TMPDIR" 2>/dev/null

zs_sichere "$BASE/config/plugins/$PFOLDER/robo.json" "$TMPDIR/robo.json"
cp -p "$BASE/log/plugins/$PFOLDER/robo.log"     "$TMPDIR/robo.log"  2>/dev/null

# Der Zeitpunkt der letzten Reinigung, je Roboter.
#
# Was gesichert wird, richtet sich nach dem, was der CODE schreibt, nicht nach
# dem Archivinhalt. ro_state() legt data/plugins/<ordner>/last_<n>.json an
# (robo_lib.php), und data/plugins/<ordner>/ raeumt der Installer beim Upgrade
# ab - genau wie config/plugins/<ordner>/. Bis 1.1.3 wurde die Datei nicht
# mitgesichert: nach jedem Update stand "letzte" wieder auf 0, der Zeitpunkt
# der letzten Reinigung war in Loxone weg, und der erste Zustandswechsel
# danach wurde anders bewertet als vorher.
mkdir -p "$TMPDIR/data" 2>/dev/null
cp -p "$BASE/data/plugins/$PFOLDER"/last_*.json "$TMPDIR/data/" 2>/dev/null
# 1.1.33: die Merker der Automatik "alle weg" je Roboter (auto_<n>.json, ro_auto_merker_datei()): Tag des letzten
# Automatikstarts und "eigene Reinigung laeuft". Bis 1.1.32 gingen sie beim Update verloren - danach konnte der
# Roboter am selben Tag ein zweites Mal automatisch starten, und eine laufende Reinigung wurde beim Heimkommen
# nicht mehr zur Station geschickt (Hinweis eines Pruefers, am Code bestaetigt 07.11.2026).
cp -p "$BASE/data/plugins/$PFOLDER"/auto_*.json "$TMPDIR/data/" 2>/dev/null
# M3 (Durchgang 01.10.2026): die Vormerkungen zum Abraeumen zurueckbehaltener
# MQTT-Themen (altes Praefix, ausgetragener Roboter, MQTT aus) - sonst stuenden
# sie nach dem Update weiter im Broker, und die Deinstallation kennte sie nicht.
zs_sichere "$BASE/data/plugins/$PFOLDER/mqtt_raeumen.json" "$TMPDIR/data/mqtt_raeumen.json"

zs_schluss
# befehle/ ueberlebt das Update bewusst nicht: die Befehlsbruecke legt den Ordner samt Optionsdatei beim
# Start neu an (Regeln/06, Entscheidung des Hausherrn 15.11.2026). Alles andere im Datenordner traegt der
# Baustein unten ueber das Update.
UPGD_OHNE="befehle"
# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): den ganzen Datenordner
# [upgrade_daten] neben den Ordner sichern; misslingt das, bricht die Aktualisierung mit Rueckgabe 2 ab.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
else
    echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt installiert."
    exit 2
fi
exit 0
