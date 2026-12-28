# LoxBerry-Plugin: Saugroboter (Valetudo)

Version 1.1.51 · LoxBerry ab 3.0 · PHP 7.4 und 8.x · am Gerät gemessen mit Valetudo und mit dem Xiaomi T12

Bindet Saugroboter an Loxone an – **mit der cloudfreien Firmware Valetudo** oder **als Xiaomi-Saugroboter direkt
über miIO** (ohne Valetudo, im Heimnetz, ohne Cloud im Betrieb). **Bis zu fünf Roboter**, beide Arten gemischt.

* **Valetudo:** **eine** Abfrage statt vier und eine saubere **Statuszahl** statt zusammengesuchter
  Textbruchstücke.
* **Xiaomi:** am Gerät gemessen mit dem **Xiaomi Robot Vacuum T12** (`xiaomi.vacuum.b106bk`) – Start, Heimfahrt,
  Status und Fehlerwerte; dazu `xiaomi.vacuum.c103`, andere Modelle mit Warnung. Dieselben MQTT-Themen und Befehle
  wie bei Valetudo; was der Roboter nicht meldet, steht auf -1.
* **Token aus der Xiaomi-Cloud:** das Plugin holt den Token mit dem Mi-Home-Konto (Captcha und Zweitfaktor im
  Plugin, Kennwort nie gespeichert) – mehrere Roboter in einem Zug. Von Hand eintragen geht weiter.

Die Werte gehen per MQTT an das MQTT-Gateway (Virtuelle Eingänge), Befehle über die Befehlsbrücke (zwei Haken,
ab Werk aus). Der bisherige Weg mit einfachen GET-Aufrufen und Aktionstoken bleibt für bestehende Anlagen.

Kompatibel mit LoxBerry 3.x und **LoxBerry 4** (reines PHP, PHP 7.4 und 8.x).

## Neu in 1.1.51

- **Behoben – alte Meldungen nach einem Neustart:** Steht ein Roboter mit einer Störung, ist ein Ereignis von Valetudo noch nicht quittiert oder kam die Wartungserinnerung heute schon, meldete das Plugin dasselbe nach jedem Neustart des LoxBerry noch einmal. Es merkt sich jetzt dauerhaft, was es gemeldet hat; der Merker übersteht Neustart und Aktualisierung.
- **Behoben – offene Ereignisse jede Woche neu:** Ein nicht quittiertes Ereignis von Valetudo kam nach sieben Tagen erneut. Jetzt wird jedes Ereignis genau einmal gemeldet, solange es offen ist.
- Eine neue Störung, ein neues Ereignis und die tägliche Wartungserinnerung kommen wie bisher sofort.
- Auch wenn sich im Datenordner des Plugins nichts speichern lässt, etwa weil die Speicherkarte voll ist, kommt jede Meldung nur einmal. Ein Hinweis darauf steht im Protokoll.
- **Ansagen und SignalBot:** Steht dieselbe Meldung mehrfach in der Warteliste, geht sie nur einmal hinaus. Was während einer laufenden Ansage dazukommt, geht gleich danach hinaus und bleibt nicht liegen. Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus. Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus. Wer die Ansage ausschaltet, während eine Meldung noch auf das Ende der Sperre wartet, bekommt sie über SignalBot, sofern das eingeschaltet ist.
- **Behoben – Ereignisse verschiedener Art:** Kam kurz nach einem Ereignis von Valetudo ein anderes, etwa nach „Staubbehälter voll“ „Wischmodul prüfen“, fiel es in die Sperre des ersten und wurde weder angesagt noch an SignalBot gemeldet. Die Sperre gilt jetzt je Art des Ereignisses.
- **Automatik „Saugen, wenn alle weg sind“:** Lässt sich im Datenordner nichts speichern, etwa weil die Speicherkarte voll ist, startet sie trotzdem nur einmal am Tag und hört nach drei abgewiesenen Versuchen auf.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.
- **SignalBot ohne Broker:** Ist der MQTT-Broker gerade nicht erreichbar, holt das Plugin die Meldung einer anhaltenden Störung nach, ebenso ein offenes Ereignis und die Wartungserinnerung, sobald er wieder da ist. Bisher ging sie verloren.
- **Roboter mit neuer Nummer:** Bekommt ein Roboter eine andere Nummer, weil darüber ein Eintrag entfernt oder eingefügt wurde, geht seine Meldung mit: Sie kommt nicht noch einmal, und eine noch wartende geht nicht verloren.

## Neu in 1.1.50

- **Healthcheck in allen Plugins gleich:** Der Healthcheck läuft jetzt über ein gemeinsames Modul. Die Meldungen gibt es in Deutsch und Englisch, ein Fehler nennt den Namen des Plugins, und bricht die Selbstprüfung ab, steht das da statt eines Fragezeichens. Neu geprüft werden das MQTT-Gateway und die Haken im Gateway V2 (als Hinweis). Weist ein Roboter Kennwort oder Token ab, steht das mit seinem Namen da. Unbekannte Einträge in der Einstellungsdatei sind nur noch ein Hinweis, kein Fehler mehr.
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher meldete das Plugin dort zu Unrecht, das Gateway sei aus.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 1.1.49

- **Neuer Reiter „Schaubild“:** Er zeigt je Roboter eine Karte mit Zustand, Akku und letzter Reinigung, dazu die Restlaufzeit der Verschleißteile als Balken mit der Warngrenze als Linie, die sich ziehen lässt. Starten, Anhalten, zur Station schicken und einen Raum reinigen gehen dort ebenfalls; Schalten ist ab Werk aus. Der Probelauf nennt Thema, Wert und Adresse für Loxone, darunter stehen die letzten 20 Befehle.
- **Berichtigt – ungültige Angaben zur Sprachausgabe:** Steht in der Konfigurationsdatei ein ungültiger Wert (etwa der Port 0 nach einer Bearbeitung von Hand), gilt die Ansage als ausgeschaltet. Bisher arbeitete das Plugin mit dem ungültigen Wert weiter. Der gelbe Kasten über den Reitern nennt das Feld und den Stand, der wirklich gilt.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 1.1.48

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.
- In der Oberfläche fehlte an einzelnen Stellen das Leerzeichen zwischen zwei Angaben, weil PHP den Zeilenumbruch hinter `?>` verschluckt (etwa „Zustandaus“ statt „Zustand aus“); berichtigt.

## Neu in 1.1.46

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php`.
- **Gespeicherte Einstellungen, die beim Laden nicht gelten (Entscheidung des Hausherrn 23./24.11.2026, Regeln/05 „Lade-Beanstandungen“):** Trägt die Konfigurationsdatei einen ungültigen Wert, arbeitet das Plugin weiter mit einem gültigen, sagt es aber jetzt. Ein gelber Kasten über den Reitern nennt jetzt jedes Feld mit gespeichertem und verwendetem Wert, die Selbstprüfung im Reiter *Test* zeigt die Zeile „Gelten die gespeicherten Einstellungen beim Laden so, wie sie gespeichert sind?“ rot, und das Protokoll nennt die Namen einmal je Änderung. Bis 1.1.45 geschah das still – ungültige Werte der Automatik (Heimkehr, Minuten, Akku, Zeitfenster, Kalender) wurden auf die Vorgabe gesetzt, Roboter- und Raumlisten gefiltert –, und jedes Speichern schrieb die bereinigte Konfiguration in die Datei. Ein unveränderter gemeldeter Wert verhindert das Speichern nicht mehr. Speichern behält bei einem genannten Feld, das Sie nicht ändern, den gespeicherten Wert, und die angezeigten Werte übernimmt nur der Knopf „Angezeigte Werte übernehmen“ mit gesetztem Haken. Token und Zugangsdaten erscheinen in keiner Meldung mit ihrem Wert, das Protokoll nennt keinen Wert. Gemeinsames Sicherungsmodul 1.3.0.
- **Token „0“ und Vervollständigen (Entscheidung des Hausherrn 24.11.2026):** Ein gespeichertes Aktionstoken „0“ gilt jetzt als vorhanden und wird nicht mehr beim Öffnen der Oberfläche still durch ein neues ersetzt; wie jedes Token in falscher Form wird es genannt, ohne seinen Wert zu zeigen. Fehlende Einstellungen werden jetzt auch dann ergänzt, wenn ein anderer gespeicherter Wert ungültig ist; der ungültige Wert bleibt dabei in der Datei stehen und wird weiter genannt. Bis 1.1.45 unterblieb das Ergänzen in diesem Fall ganz.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.

## Neu in 1.1.45

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).

## Neu in 1.1.44

- Die Kopfzeile zeigt jetzt die installierte Fassung in derselben Form wie alle Plugins (bisher über eine eigene Fassungsfunktion).

## Neu in 1.1.43

- **Geändert – PHP-Abfrage der Upgrade-Marke nach der gemeinsamen Regel:** Der Minutenlauf (`bin/cron.php`) und das Vervollständigen der Konfiguration lesen die Marke einer laufenden Aktualisierung jetzt nach derselben Regel wie der Takt selbst: Sie gilt nur, wenn sie eine Unixzeit enthält, die nicht in der Zukunft liegt und weniger als eine Stunde zurückliegt. Bis 1.1.42 zählte die Änderungszeit der Datei; eine Marke mit unlesbarem Inhalt, mit einer Zeit aus der Zukunft oder mit einer Zeit älter als eine Stunde hielt den Lauf dann bis zu einer Stunde lang an, obwohl der Takt sie schon nicht mehr gelten ließ. Gemessen auf dem Arbeitsrechner (WSL mit PHP 8.3, Windows mit PHP 7.4 und 8.4) an zehn Fällen, die Fassung 1.1.42 zur Gegenprobe; am Gerät nicht gemessen.
- **Neu – Prüfzeile „Ist die Systemuhr synchron?“ (gemeinsames Uhrmodul):** Der Reiter „Test“ vergleicht die Systemuhr des LoxBerry mit der Kopfzeile Date der Antworten von der Xiaomi-Cloud und meldet nur: Haken bis 30 s Abweichung, gelber Punkt darüber, ohne Messung „nicht feststellbar“. `timedatectl` steht nur als Hinweis dabei. Die letzte Abweichung liegt in `data/plugins/saugrobo/uhr.json`; dafür liest das Plugin bei den Anfragen beim Holen der Schlüssel (gemeinsames Modul xiaomi_cloud.php 1.0.2) die Kopfzeile Date mit, am Abruf selbst ändert sich nichts. Die Cloud wird nur beim Holen der Schlüssel gefragt; eine Messung älter als 30 Tage gilt deshalb als „nicht feststellbar“. Ob eine falsche Uhr die Anmeldung bricht, ist nicht gemessen. Gemessen auf dem Arbeitsrechner: Selbsttest des Moduls unter PHP 7.4, 8.4 und 8.5 und mit Python, Kreuzprobe PHP/Python, Syntax aller geänderten Dateien; die Messung gegen die echte Cloud und am Gerät ist nicht gemessen.

## Neu in 1.1.42

- **Geändert – Takt ruht während des Updates schon in der Schale:** Der Minutentakt endet bei laufender Aktualisierung jetzt, bevor PHP startet. Bis 1.1.41 hielt erst `cron.php` an; der Takt schrieb vorher nur eine Zeile in `cron.log`, Daten gingen nicht verloren. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 1.1.41

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (4 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 1.1.40

- **Verhalten geändert – Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.3:**
  - Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weiter weg, werden jetzt aber mit ihrem Namen genannt, nie mit ihrem Wert. Bis 1.1.39 fielen sie still weg.
  - Jede unbekannte Einstellung wird in der Meldung genau einmal genannt.
  - Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 4 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 1.1.39

Am Gerät nicht gemessen. Gemessen wurde mit einem Prüfstand unter PHP 7.4 und 8.4 auf dem Arbeitsrechner, der über einen Webserver die echten Knöpfe drückt, und mit einem nachgestellten Update-Lauf (WSL).

- **Verhalten geändert – „Einstellungen sichern“ und „Einstellungen zurückspielen“ laufen über das gemeinsame Sicherungsmodul (Fassung 1.2.3):**
  - Die Sicherungsdatei trägt im Kopf das Kennzeichen des Plugins (`_plugin` = `LoxBerry-Plugin-Saugroboter-Valetudo`) und die Fassung (`_fassung`). Eine Datei eines anderen Plugins und eine Datei ohne Kennzeichen werden als Ganzes abgewiesen. Sicherungen von 1.1.2 bis 1.1.38 werden an ihrem Kopf `_hinweis` erkannt und weiter angenommen; die Meldung sagt das. Bisher wurde eine fremde Datei gelesen wie eine eigene.
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei und in den Blöcken (Roboterliste, Benachrichtigungen, Sprachausgabe, Automatik, Regeln „Wann gesprochen wird“). Die übrigen Einstellungen werden zurückgespielt. Bisher wies ein unbekannter Name die ganze Datei ab.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige Wert bleibt, und die Meldung nennt den Namen. Bisher galt das nur für das Aktionstoken, und zum Beispiel ein leeres MQTT-Thema wies die Datei ab. In den Einträgen der Roboterliste bleibt es wie bisher: ein leeres Kennwort in der Datei ist ein leeres Kennwort.
  - Fehlt einer Sicherung eine Einstellung, die ihre Fassung noch nicht kannte, behält sie ihren geltenden Wert, und die Meldung nennt sie. Bisher gingen dabei „Befehle über MQTT annehmen“, „Eingreifende Befehle über MQTT annehmen“, die Automatik und die Regeln „Wann gesprochen wird“ auf die Werkseinstellung.
  - Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es.
  - Die Meldung sagt, was mit dem Abruf geschieht: Neu gestartet wird nichts; der Minutentakt liest die zurückgespielten Einstellungen bei seinem nächsten Lauf.
  - Unverändert: Eine Datei mit einem unzulässigen Wert ändert gar nichts, alle Beanstandungen werden genannt. Aktionstoken, Anmeldung an Valetudo und Token der Xiaomi-Roboter gehören in die Datei, die Sprechtoken nicht. Die Zweitschrift zieht mit; eine Datei darf höchstens 256 KB groß sein.
- **Der Datenordner übersteht ein Update:** Bei jedem Update löscht LoxBerry den Datenordner des Plugins (`data/plugins/saugrobo/`). Bis 1.1.38 brachte das Plugin davon nur den Zeitpunkt der letzten Reinigung (`last_*.json`), die Merker der Automatik (`auto_*.json`) und die vorgemerkten MQTT-Altwerte (`mqtt_raeumen.json`) hinüber; verloren gingen unter anderem der Zustand und die Wächter-Merker der Befehlsbrücke (`befehle/`). Jetzt sichert `preupgrade.sh` über den gemeinsamen Baustein `upgrade_daten.sh` (Fassung 1.0.0) den ganzen Datenordner mit Unterordnern, Rechten und Zeitstempeln neben den Ordner (`data/plugins/saugrobo.upgrade_daten/`, Ordner 0700) – ohne Sperr- und PID-Dateien und Sockets – und zählt die Kopie Datei für Datei gegen. `postinstall.sh` spielt als Erstes jede Datei zurück, die nach dem Update fehlt; bei einer Neuinstallation geschieht dort nichts. Danach wird die Sicherung entfernt. Die drei bisherigen Einzelsicherungen bleiben wie sie sind.
- **Verhalten geändert – lieber kein Update als ein leerer Datenordner:** Lässt sich der Datenordner nicht vollständig sichern (zu wenig Platz, fehlende Rechte, eine unlesbare Datei), meldet `preupgrade.sh` das mit `<FAIL>` und bricht die Aktualisierung ab; die bisherige Fassung bleibt mit ihrem Datenordner installiert. Eine Sicherung, die älter als eine Stunde ist, wird nicht eingespielt und bleibt liegen; die Deinstallation räumt sie mit ab.

## Neu in 1.1.38

- **Berichtigt: alle übrigen Messwerte werden auf ihren Wertebereich geprüft – wie in 1.1.37 Dauer und Fläche der letzten Reinigung.** Bisher gingen bei Valetudo Batterie, Fehlercode, Gesamtfläche, Zahl der Reinigungen, die Reststunden der Verbrauchsteile und die Zahl der offenen Ereignisse ohne Prüfung hinaus; ein Verbrauchsteil in Minuten konnte negativ unter -1 werden, und ein Verbrauchsteil in Prozent wurde still auf 0 bis 100 zurechtgebogen. Beim Xiaomi-Treiber wurde ein negativer Fehlerwert still zu 0, und ein Wert außerhalb des Bereichs bei Akku, Dauer, Fläche und Verbrauchsteilen wurde ohne Protokollzeile zu -1.
- Jetzt gilt für jeden dieser Werte der Feldbereich der Vorlage (Batterie 0 bis 100 %, Fehlercode 0 bis 100000, Gesamtfläche 0 bis 10000000 m², Reinigungen 0 bis 100000, Verbrauchsteile 0 bis 10000 h bzw. 0 bis 100 %, offene Ereignisse 0 bis 99). Liegt ein Wert außerhalb oder ist er keine Zahl, gilt -1. Das Plugin rechnet nichts um und biegt nichts zurecht. Das Protokoll nennt den Rohwert einmal je Wechsel und meldet einmal, wenn der Wert wieder im Bereich liegt. Meldet das Gerät einen Wert gar nicht, bleibt es wie bisher bei -1 ohne Zeile.
- Fehlercode und offene Ereignisse können damit -1 werden; ihr Feldbereich in der Vorlage beginnt jetzt bei -1 statt 0. Wer die Vorlage früher eingelesen hat, sollte an diesen beiden Eingängen -1 zulassen; sonst setzt Loxone dort den Wert aus „Wert, wenn außerhalb des Bereichs“. Der Fehlerzustand (Status 9) und die Ereignismeldungen hängen nicht an dieser Zahl und bleiben, wie sie waren.
- Eine ältere Messung im Zwischenspeicher (`/tmp/<ordner>/gemessen_N.json`) mit einem Wert außerhalb des Bereichs wird beim Lesen zu -1, wie in 1.1.37 bei Dauer und Fläche.
- Die Zeile „Messwerte im Wertebereich der Felder“ im Reiter Test nennt jetzt auch diese abgewiesenen Rohwerte mit Roboter, Feld und Grenze.
- Gemessen im Prüfstand unter PHP 7.4, 8.4 und 8.5 auf dem Arbeitsrechner, mit einer Valetudo-Attrappe. Nicht gemessen am LoxBerry und am Roboter.

## Neu in 1.1.37

- **Berichtigt: Dauer und Fläche der letzten Reinigung werden bei Valetudo auf ihren Wertebereich geprüft.** Ein Roborock S5 mit Valetudo 2026.05.0 lieferte als Dauer der aktuellen Statistik den Rohwert 1794060600. Bis 1.1.36 teilte das Plugin ihn ohne Prüfung durch 60 und sandte `saugrobo/dauer 29901010` (retained); der Miniserver meldete für den Eingang „Außerhalb des Wertebereichs“. Valetudo reicht den Wert des Roboters unverändert durch. Der Rohwert passt zu einem Unix-Zeitstempel; am Roboter gemessen ist das nicht.
- Jetzt gelten für Valetudo dieselben Grenzen wie für den Xiaomi-Treiber und wie der Feldbereich der Vorlage: Dauer 0 bis 600 min, Fläche 0 bis 1000 m². Liegt ein Wert außerhalb oder ist er keine Zahl, gilt -1 („meldet das Gerät nicht“). Das Plugin rechnet den Wert nicht um und rät nicht, was er bedeuten könnte. Das Protokoll nennt den Rohwert einmal je Wechsel und meldet einmal, wenn der Wert wieder im Bereich liegt.
- Ein schon gesendeter Wert außerhalb des Bereichs wird beim nächsten Lauf durch -1 ersetzt, auch wenn der Roboter gerade nicht antwortet oder die Statistik nicht lesbar ist. Eine ältere Messung im Zwischenspeicher (`/tmp/<ordner>/gemessen_N.json`) mit einem solchen Wert wird beim Lesen ebenfalls zu -1.
- Neue Zeile im Reiter Test: „Messwerte im Wertebereich der Felder“. Sie nennt einen abgewiesenen Rohwert mit Roboter und Grenze und prüft alle übrigen Felder gegen ihren Bereich (ohne `ALTER`).
- Die Anzeige „Letzte Reinigung“ zeigt bei einer Dauer von -1 einen Strich statt „-1 min“.
- Gemessen im Prüfstand unter PHP 7.4, 8.4 und 8.5 auf dem Arbeitsrechner, mit einer Valetudo-Attrappe und einem UDP-Lauscher statt des Gateways. Nicht gemessen am LoxBerry und am Roboter.

## Neu in 1.1.36

- **Konfiguration wird vervollständigt:** Fehlen in `robo.json` Einstellungen, die eine neuere Fassung mitbringt, trägt der Minutenlauf (`bin/cron.php`) sie jetzt einmal mit ihrer Vorgabe in die Datei ein. Bisher ergänzte das Plugin fehlende Einstellungen nur beim Lesen; in die Datei kamen sie erst beim nächsten Speichern im Formular. Am Gerät fehlte am 11.11.2026 `ansage_regeln` (die Einstellungen „Wann gesprochen wird“, in den Vorgaben seit 1.1.33). Das Protokoll nennt die ergänzten Namen in einer Zeile, nie die Werte.
- Geschrieben werden die Werte, die in der Datei stehen, plus die fehlenden Vorgaben, mit Rechten 0600 und samt Zweitschrift. Einstellungen, die das Plugin nicht kennt, bleiben stehen; geschrieben wird nur, wenn etwas fehlt. Fehlen in einer eingerichteten Datei `mqtt_enabled` oder `endpunkt_ein`, wird wie beim Lesen 0 bzw. 1 eingetragen; am Verhalten ändert sich also nichts. Steht in der Datei ein Wert, den auch das Speichern im Formular abweisen würde, wird nichts geschrieben, und das Protokoll nennt den Grund einmal.
- Nicht angefasst werden eine fehlende, leere oder beschädigte Datei und eine Datei ohne Aktionstoken; das bleibt Sache der Selbstheilung. Während einer Aktualisierung und im Nur-Lesen-Betrieb des Endpunkts geschieht nichts. Das Aktionstoken selbst wird nie eingetragen.
- Gemessen ist das im Prüfstand unter PHP 7.4 und 8.4 auf dem Arbeitsrechner, an einer `robo.json` in der Gestalt vom Gerät (mit `ansage_token_herkunft`, ohne `ansage_regeln`). Nicht gemessen ist es an einem LoxBerry und nicht an einem vollständigen Minutenlauf; die Aufrufstelle ist nur im Quelltext geprüft.
- Leere Objekte (`{}`) in der Datei bleiben beim Vervollständigen erhalten, auch verschachtelte und solche unter unbekannten Schlüsseln; sie werden dabei nicht zu leeren Listen (`[]`).

## Neu in 1.1.35

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 1.1.34

- **Berichtigt:** Die Installationsskripte (Installation, Update, Deinstallation) schrieben seit 1.1.33 bei jedem Lauf die Meldung `[: missing ]` ins Protokoll, und ihre Prüfung, ob `data/plugins` vorhanden ist, griff nicht mehr. Auf einem LoxBerry richtete das keinen Schaden an, die Wurzel ist dort vollständig. Jetzt prüfen die Skripte wieder alle drei Bedingungen (`config/plugins`, `data/plugins`, `config/system/general.json`) ohne Fehlermeldung.

## Neu in 1.1.33

- **Healthcheck und Reiter *Test* melden nach dem Speichern der Einstellungen keinen Konfigurationsfehler mehr.** Bis 1.1.32 galten die beiden Einstellungen der Sprachausgabe „Wann gesprochen wird“ und die Herkunft übernommener Sprechtoken als fremde Schlüssel; sobald sie in der Konfiguration standen, zeigte der LoxBerry-Healthcheck Rot („Die Konfiguration ist beschädigt oder trägt fremde Schlüssel“), obwohl alles in Ordnung war.
- „Einstellungen sichern“ nimmt jetzt auch die Regeln „Wann gesprochen wird“ mit. Eine Sicherung aus einer früheren Fassung wird weiter angenommen; die Regeln gelten dann ab Werk. Übernommene Sprechtoken bleiben beim Zurückspielen übernommen.
- Ein Update merkt sich, ob die Automatik „Saugen, wenn alle weg sind“ heute schon gestartet hat und ob ihre Reinigung gerade läuft. Bisher ging das beim Update verloren: der Roboter konnte am selben Tag ein zweites Mal starten.
- Eine Xiaomi-Zeile lässt sich austragen, auch wenn in ihren grauen Valetudo-Feldern noch ein Benutzername steht. Die Meldung „Adresse fehlt“ sagt, was zum Austragen zu leeren ist.
- Die Loxone-Vorlage der MQTT-Befehle enthält für jeden eingerichteten Roboter ab Nummer 2 die fertigen Befehle (bisher nur Hinweise zum Abtippen).
- **Automatik: an Feiertagen oder an Sonn- und Feiertagen nicht saugen** (Reiter *Einstellungen*, Abschnitt „Automatik“, ab Werk: keine Einschränkung). Das Plugin liest dafür den Kalender des Plugins Ferien und Feiertage (dort im Reiter MQTT „Kalendertage an andere Plugins geben“ einschalten). Kommt kein Kalender an oder gilt er nicht für heute, startet die Automatik nicht; der Reiter *Test* zeigt die Zeile „Kalender empfangen“.
- **Automatik: nur bestimmte Räume** – je Roboter ein Feld für Raum-IDs (zum Beispiel `1,4`, bei Valetudo auch `1,4x2`). Leer heißt wie bisher die ganze Wohnung. Die IDs zeigt der Reiter *Test* unter „Räume (Segment-IDs)“. Beim Xiaomi T12 ist die Raumreinigung am Gerät noch nicht geprüft.
- **Xiaomi T12: Wischwasser einstellbar** (Befehl `wasser` mit `low`, `medium` oder `high`; der T12 kennt nur diese drei Stufen, `off`, `min` und `max` werden mit „nicht unterstützt“ abgewiesen). Am Gerät gemessen: umgestellt, nachgelesen, zurückgestellt.
- Kleinigkeiten: `cron.php` weist unbekannte Schalter ab, statt einen vollen Lauf zu starten; die Installationsskripte prüfen die LoxBerry-Wurzel überall gleich; die Deinstallation prüft den Ordnernamen vor dem Löschen; die Testansage hat nur noch einen Zweig im Code.

## Neu in 1.1.32

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 1.1.31

- **Saugen, wenn alle weg sind – ohne eigene Loxone-Logik.** Im Reiter *Einstellungen*, Abschnitt „Automatik“, gibt es je Roboter den Haken „Automatisch saugen, wenn alle weg sind“ (ab Werk aus). Ist er an, startet das Plugin den Roboter selbst, sobald alle seit mindestens 10 Minuten weg sind – nur zwischen 09:00 und 18:00, höchstens einmal am Tag, nur wenn er in der Station steht, mit mindestens 80 % Akku und ohne Störung. Alle Werte sind einstellbar.
- **Zurück zur Station, wenn jemand heimkommt** (Haken, ab Werk an) – aber nur, wenn die Automatik die Reinigung selbst gestartet hat. Was von Hand, in der App oder aus Loxone gestartet wurde, fährt weiter.
- **Woher das Plugin weiß, wer da ist:** vom Plugin BLE-Scanner NG (dort „Anwesenheit für andere Plugins bereitstellen“ einschalten; das Plugin liest `haus/anwesenheit/jemand` und das Lebenszeichen `haus/anwesenheit/zaehler`). Kommt nichts an, tut die Automatik nichts – sie folgert nie „alle weg“ aus Stille. Der Reiter *Test* zeigt „Anwesenheit empfangen: …, zuletzt um …“ und je Roboter, worauf die Automatik gerade wartet.
- **Wer das schon in Loxone gebaut hat** (Seite „Saugroboter“, Schalter „nur reinigen, wenn alle abwesend“), lässt die neuen Haken aus – sonst starten zwei Stellen den Roboter.
- Jede automatische Aktion steht im Protokoll; mit dem neuen Haken „Automatik“ unter *Meldungen* (ab Werk an) kommt dazu eine kurze Meldung wie „Saugroboter OG startet, weil alle weg sind.“ – als Ansage (wenn die Sprachausgabe an ist) und im Meldefenster für Loxone und MQTT.
- Nach einer Beanstandung im Formular bleibt jetzt auch die Eingabe in der fünften Roboterzeile stehen (bisher nur vier).

## Neu in 1.1.30

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Formular:** Tafel- und HomePod-Felder gehören jetzt zu den Feldern, die eine Beanstandung im Formular mitführt und markiert. Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.
- **Sicherung zurückspielen:** Ungültige Regeln der Sprachausgabe in der Datei werden gemeldet und die Datei wird abgewiesen, statt sie still zu übergehen.
- **Ruhezeit:** `?cmd=ruhezeit&p=22:00-07:00` meint jetzt Ortszeit; das Plugin rechnet nach UTC um, wie Valetudo sie führt, und zeigt Ortszeit an. Bisher galt sie um eine (Winter) oder zwei Stunden (Sommer) versetzt. Valetudo speichert feste UTC-Zahlen: Nach dem Wechsel der Sommerzeit den Befehl einmal neu senden. Wer die Verschiebung von Hand ausgeglichen hat, stellt die Ruhezeit neu ein.
- **Fertig-Meldung:** Sie kommt auch, wenn der Roboter pausiert und dann heimgeschickt wird; `letzte` zählt mit.
- **Ereignisse:** Mehrere offene Valetudo-Ereignisse werden jedes für sich gemeldet, nicht erst nach dem Quittieren des letzten.

## Neu in 1.1.29

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 1.1.28

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. Ausschalten: Reiter *Einstellungen*, Haken „Auch auf offenen Dashboard-Tafeln ansagen“; ein gespeichertes Aus bleibt. Es gelten dieselben Regeln wie für die Lautsprecher.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 1.1.27

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt Sprachausgabe, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** Reinigung fertig, Fehler, Valetudo-Ereignis, Verbrauchsmaterial; die Haken unter „Meldungen“ gelten für Benachrichtigung und Ansage gemeinsam. Der Haken „Audioausgabe aktiv“ steht ab Werk an, gespeichert bleibt gespeichert.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Reiter *Test* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage im Reiter *Test* spricht immer.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.
* **Berichtigt:** Der Leser der Haus-Themen hat jetzt auch beim Lesen eines Pakets eine feste Frist.


## Neu in 1.1.26

Bilder der Einbindung erneuert: Das Bild der Hauptseite „Saugroboter“ zeigt die neu angeordnete Seite. Sonst keine Änderung gegen 1.1.25.

## Neu in 1.1.25

Pflegefassung der Nachtwelle (29.10.2026), ohne Änderung an Abruf, MQTT oder Befehlen; neu sind der Selbsttest für
Gateway V2 und mehrere Lautsprecher gleichzeitig für die Ansagen:

* **Selbsttest MQTT-Gateway V2:** Die Selbstprüfung im Reiter *Test* hat eine neue Zeile „MQTT-Gateway V2:
  Datenpunkte angehakt“. Sie liest `config/system/subscriptions.json` und nennt jedes Thema der Hakenliste (Reiter
  *Einbindung in Loxone*, Schritt 2), das im Gateway nicht angehakt ist, und jedes mit „N“, dem „Noncached“ fehlt.
  Unter Gateway V1 oder bei ausgeschaltetem MQTT „trifft nicht zu“. Hakenliste und Selbsttest kommen aus derselben
  Funktion.
* **Kopf, Zeile MQTT:** Groß steht weiter der Schalter dieses Plugins, klein darunter jetzt der Autostart des
  MQTT-Gateways (ein/aus, „nicht feststellbar“ ohne MQTT-Abschnitt in der LoxBerry-Konfiguration) – wie in den
  übrigen Plugins.
* **Gemeinsame Sprachausgabe 1.2.1** (bisher 1.2.0).
* **Mehrere Lautsprecher gleichzeitig (Sprachmodul 1.2.1):** Unter der Ausgabeart (jetzt „Ziel 1“) nimmt die Tabelle
  *Weitere Ausgabeziele (gleichzeitig)* bis zu fünf weitere Ziele auf – etwa Google-Lautsprecher (Chromecast 4 Lox NG)
  in einem Raum und Amazon Echo (Alexa-NG) in einem anderen neben dem Loxone Music Server. Die Ansage geht an alle
  eingeschalteten Ziele zugleich (eine Ansage dauert so lange wie das langsamste Ziel, höchstens 10 s, mit Sonos 30 s);
  scheitert eines, sprechen die anderen. Protokoll und Reiter Test nennen jedes Ziel, im Reiter Test gibt es je Ziel
  eine Testansage. Die bestehende Einstellung ist unverändert Ziel 1; ohne weitere Ziele verhält sich alles wie in
  1.1.24. Antwort an Loxone, MQTT-Themen und Brückenbefehl `ansage` bleiben, wie sie sind.
* **Vor einem Zurückgehen** auf 1.1.24 oder älter die weiteren Ziele entfernen: ältere Fassungen kennen die Liste nicht
  und fielen beim Laden auf die Werkseinstellung der Sprachausgabe zurück.
* **Reiter Test:** *Testansage* spricht wie bisher an alle Ziele; die Knöpfe *Testansage an Ziel n* daneben sprechen
  den Testsatz nur an diesem Ziel.
* Unverändert: Befehlsbrücke 1.0.2 und Xiaomi-Cloud-Modul 1.0.1 (seit 1.1.24).

## Neu in 1.1.24

* **Xiaomi-Saugroboter prominent:** Kopf dieser Beschreibung, Kasten oben im Reiter Einstellungen und Hilfe nennen
  beide Wege – Valetudo und Xiaomi direkt über miIO.
* **Mehrere Xiaomi-Roboter mit einer Anmeldung aus der Cloud:** die Liste unter „Token aus der Xiaomi-Cloud holen“
  hat Kästchen (vorangehakt sind die Roboter, die die Cloud als online meldet; neue Spalte „Cloud meldet“) und den
  Knopf „Ausgewählte übernehmen“. Steht ein Roboter schon in einer Xiaomi-Zeile (gleicher Token oder gleiche
  Adresse), werden dort nur Token und Adresse aufgefrischt – Name und Nummer bleiben; jeder andere kommt in die
  nächste freie Zeile. Eine Valetudo-Zeile mit derselben Adresse wird nur umgestellt, wenn die Cloud den Roboter als
  online meldet. Das Auswahlfeld „Eintragen in“ entfällt.
* **Code-Versand:** lehnt Xiaomi den Versand des Bestätigungscodes ab, nennt das Plugin den Grund (vorübergehende
  Sperre, zusätzliches Captcha, sonstige Antwort von Xiaomi).
* **Gemeinsame Module:** Xiaomi-Cloud-Modul 1.0.1, Befehlsbrücke 1.0.2 (die Befehlsvorlage für Loxone Config trägt
  CRLF-Zeilenenden wie die Ausfuhren der Config), Sprachmodul 1.2.0 (für diese Linie verhaltensgleich).

## Neu in 1.1.23

* **Xiaomi ohne Valetudo – Treiber „Xiaomi MIoT“ (Xiaomi T12 = `xiaomi.vacuum.b106bk`, dazu `xiaomi.vacuum.c103`;
  Belegung je Modell aus der MIoT-Spezifikation, andere Modelle mit Warnung).** Je Roboterzeile ein
  **Gerätetyp** (Valetudo | Xiaomi; jede bestehende Zeile bleibt Valetudo). Der Xiaomi-Roboter wird im Heimnetz über
  das miIO-Protokoll angesprochen (UDP 54321, AES-128 mit seinem Token, nur PHP mit openssl – kein python-miio, kein
  Cloud-Weg im Betrieb). Dieselben MQTT-Themen und Befehle wie Valetudo: Zustand, Fehler, Akku, Betriebsart,
  Saugstufe; **was der T12 nicht meldet, steht auf -1, was er nicht kann, quittiert das Plugin mit „nicht
  unterstützt“** (Reiter Einbindung: Spalte „Xiaomi T12“). Befehle start, stop, home, fan, modus, wasser (ab 1.1.33; T12: low, medium, high), segments (Raum-IDs
  ungeprüft bis zum Gerätetest). Reiter Test: Verbindungsprüfung ohne Bewegung (Gruß, Token, Raum-IDs, Modell).
* **Token:** Passwortfeld (32 Hex, nie angezeigt, nie im Protokoll, in der Sicherung wie das Kennwort), Haken
  „löschen“. **„Token aus der Xiaomi-Cloud holen“** im Reiter Einstellungen (Mi-Home-Konto; Kennwort und Anmeldung
  werden nicht gespeichert; ein Captcha zeigt das Plugin als Bild von Xiaomi zum Abtippen, einen Zweitfaktor per Mail
  oder SMS fordert man im Plugin an und trägt den Code dort ein) – Ablauf nachgebaut nach dem
  Xiaomi Cloud Tokens Extractor von Piotr Machowski (MIT); der Abruf steckt im gemeinsamen Modul `xiaomi_cloud.php`
  (dasselbe wie im BLE-Scanner NG). Anleitung bei den Einstellungen und in der Hilfe.
* **HTTP-Lesezweig nur mit `endpunkt_ein`** (Reiter Einbindung, „Bestehende Anlagen: HTTP-Endpunkt“): nach einem
  Update an, bei einer Neuinstallation aus – sonst `robo.php` → HTTP 403 `CMD;OK=0;GRUND=ENDPUNKT_AUS`. Befehle mit
  Token, `?ptest` und `?selftest` bleiben offen. Eine Sicherung aus 1.1.22 behält den geltenden Wert.
* **Hausform:** Befehlsbrücke 1.0.1, Sprachmodul 1.1.4 (neu Sonos4Lox und SonoX als Ausgabeweg – SonoX schickt die
  Ansagetexte an Google), `bin/healthcheck` (nur aus Dateien), `dpkg/apt` mit mosquitto-clients, Startmeldungen der
  Brücke (`befehle_start.log`) im Reiter Logdateien.
* **Korrekturen:** Reiter Test ist ein echter Seitenwechsel (Prüfungen, die warten, laufen dort zuverlässig); je
  Roboter ein Testblock; Kennwort/Token und „löschen“ zugleich, eine Zeile ohne Adresse mit Inhalt und zwei Zeilen mit
  derselben Adresse werden beanstandet; „Protokoll leeren“ mit Bestätigungshäkchen leert auch cron.log und
  befehle_start.log; Meldungen und Ansagen aus der Sprachdatei (de/en, mit Umlauten); falsches Valetudo-Kennwort
  heißt „Anmeldung abgewiesen“ statt „nicht erreichbar“; der Minutenlauf ruht während eines Updates; cron.log wird
  gekappt; der Endpunkt liest bei fehlender robo.json die Zweitschrift (ohne zu schreiben); Hilfelink auf die eigene
  Wiki-Seite.
* **Musterprojekt (Seite „Saugroboter“):** Anwesenheit aus dem Haus (`haus_anwesenheit_jemand` vom BLE-Scanner NG)
  statt Platzhalter, mit Lebenszeichen-Prüfung #51/#52 – schweigt die Quelle, saugt die Automatik nicht.
* **Gesamtzeit (Valetudo):** liefert der Roboter die Gesamtzeit offenbar in Millisekunden (Anzeige „498443.5 h“ statt
  498 h), rechnet das Plugin sie anhand der Anzahl der Reinigungen um und nennt das im Status; ein unplausibler Wert
  steht auf -1.
* **Bis zu fünf Roboter** (statt zwei), Valetudo und Xiaomi gemischt: fünf Zeilen im Reiter Einstellungen (leere
  Zeilen bleiben ungenutzt), je Roboter eine Namenstabelle (`saugrobo_<n>_…`), Befehle `saugrobo/befehl/<n>/<name>`
  (n = 2 bis 5), `robo.php?dev=1` bis `?dev=5`. Der Minutenlauf hält eine **Frist von 40 s** für die Abfragen ein:
  reicht die Restzeit für den schlimmsten Fall eines Roboters nicht, wird er in diesem Lauf ausgelassen
  („verspätet“ im Kopf, im Healthcheck und im Protokoll), der nächste Lauf beginnt mit einem anderen Roboter.
  Eine Konfiguration mit zwei Zeilen bleibt unverändert.
* **Xiaomi T12:** Verbrauchsmaterial (Seiten-/Hauptbürste, Filter, Wischbezug: Reststunden wie bei Valetudo, dazu
  der Restanteil in % im Status), Dauer und Fläche der letzten Reinigung und das Wischwasser – über dieselben
  MQTT-Themen wie bei Valetudo (`bseite`, `bhaupt`, `filter`, `mop`, `dauer`, `flaeche`, `wasser`).
* **„Letzte Meldung“:** eine Fehlermeldung, die nicht mehr gilt (etwa aus einer früheren Fassung), wird abgelöst,
  sobald der Roboter keinen Fehler mehr meldet – ohne neue Meldung.
* **Xiaomi T12 beim Fahren:** die Fehlerwerte 2100 bis 2199 (gemessen: 2105 in der Station, 2108 beim Reinigen) sind
  Hinweise, kein Fehler – der Zustand zeigt „reinigt (wischt)“, „pausiert“ oder „fährt zur Ladestation“ statt
  „Fehler“; der Rohwert steht im Reiter Test. Andere Werte meldet das Plugin weiter als „MIoT-Fehler n“.
* Rückweg: eine Sicherung aus 1.1.23 lässt sich in 1.1.22 nicht zurückspielen (unbekannte Felder typ/token).

## Neu in 1.1.22

Werte und Befehle über MQTT – der Weg des [LoxBerry-Plugins Musterprojekts](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt)
(Gruppe 2 der MQTT-Umstellung). Der Weg über HTTP bleibt für bestehende Anlagen unverändert.

* **MQTT ab Werk an** – nur bei einer neuen Installation. Eine bestehende Konfiguration behält ihre Einstellung.
* **Reiter „Einbindung in Loxone“ neu:** MQTT einschalten, das MQTT-Gateway (Fassung 1: das Plugin bringt sein Abo
  mit; Fassung 2: Hakenliste mit 46 Datenpunkten, drei davon „Noncached“), **Namenstabelle** mit Kopierknopf (je Wert
  ein Virtueller Eingang bzw. Virtueller Texteingang, Name genau wie das MQTT-Gateway ihn vergibt – eine Vorlage für
  Werte gibt es nicht mehr), Ausfallerkennung am Lebenszeichen `saugrobo_status_zaehler`, Befehle, die drei
  Baustein-Listen und die Gegenprobe. Die bisherigen HTTP-Schritte mit Token und Vorlagen stehen zugeklappt darunter.
* **Befehle über MQTT (Befehlsbrücke):** `saugrobo/befehl/<name>` (Roboter 2: `saugrobo/befehl/2/<name>`), Antwort
  auf `…/quittung`. Zwei Haken im Reiter MQTT, beide ab Werk aus: „Befehle über MQTT annehmen“ und „Eingreifende
  Befehle über MQTT annehmen“ (15 der 17 Befehle greifen ein; frei sind nur „piepsen lassen“ und „Ereignis
  quittieren“). Derselbe Auftrag binnen 5 s wird abgelehnt, dieselbe Wartung binnen 60 s; Saugstärke, Wischwasser,
  Betriebsart und Ruhezeit prüft weiter die 60-s-Bremse des Plugins. Neue Vorlage `VQ_saugroboter_mqtt.xml`
  (Knopf „Vorlage MQTT-Befehle“). Das Lebenszeichen der Brücke steht auf `saugrobo/status/befehle` (1 läuft, 0 aus,
  -1 gestört).
* **-1 statt 0**, wenn das Gerät keinen Akkustand (`BATT`/`batt`) oder keine Reinigungsbilanz (Fläche, Dauer,
  Gesamtwerte) liefert – über MQTT und HTTP. Wer in eigener Logik 0 als „leer“ las, sieht jetzt -1. Bereits
  importierte HTTP-Eingänge behalten MinVal 0; wer -1 sehen will, stellt MinVal am Eingang auf -1.
* **Musterprojekt-Seiten:** „Saugroboter“ (50 Zeilen, neu: Akku-Mindeststand für die Automatik, Reinigungsdauer
  heute, letzte Meldung als Text), „Saugroboter Wartung“ (43, Fehlertext) und „Saugroboter Steuerung“ (42), mit neuen
  Bildern. Wer die Seiten schon gebaut hat: Eingänge nach der Namenstabelle anlegen und die Befehle am Ausgang
  „LoxBerry MQTT-Gateway“ neu verbinden.
* Text zu `status/ts` berichtigt: daraus in Loxone kein Alter rechnen (Loxone rechnet in Ortszeit); die
  Ausfallerkennung nimmt `status/zaehler`.

## Neu in 1.1.21

Hinweis zur Analogwertvalidierung berichtigt.

## Neu in 1.1.20

Einbindung in Loxone: Eingang En der Analogwertvalidierung nicht negieren (Hinweis und Bild); ohne diese
Korrektur löste die Ausfallmeldung nie aus. Wer die Seite schon gebaut hat: Haken bei ‚En‘ entfernen.

## Neu in 1.1.19

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt): Der Reiter „Einbindung in
Loxone“ zeigt drei Baustein-Listen – Werte, Meldungen und Automatik (saugt, wenn niemand da ist; fährt
heim, wenn jemand kommt), Wartung, Station und Ereignisse sowie die Steuerung mit allen Befehlen –, je mit
Bild und Schritt-für-Schritt-Anleitung (44, 42 und 42 Zeilen statt 21).

## Neu in 1.1.18

Reiter „Einbindung in Loxone“: Baustein-Liste aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt)
mit Bild, eine Zeile je Baustein (21 statt 32 Zeilen, nur die Hauptvariante).

## Neu in 1.1.17

Baustein-Liste in der Schreibweise des Leitungswerkzeugs, gemeinsame Sprachausgabe 1.1.2.

* **Baustein-Liste (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ nennt die
  Quellen in fester Form: `Ausgang von ROBO_BATT (#2)` statt „Eingang = #2 (ROBO_BATT)“,
  `Ausgang von #27`, an den Statusbausteinen `V1 = …`. Was aus der eigenen Anlage kommt (Anwesenheit,
  Zeitfenster, Reinigung beendet), bleibt in Worten. Gleiche Bausteine, gleiche Verbindungen.
* **Sprachausgabe: richtige Werksart.** Ab Werk ist der Loxone Music Server als Ausgabe gewählt (gesprochen
  wird erst mit dem Haken „Audioausgabe aktiv“); die Seite sagte bisher „Ab Werk aus“. Jetzt steht dort
  der Music Server mit „(ab Werk)“ und der Hinweis, dass erst mit eingetragener Adresse und gesetztem
  Haken „Audioausgabe aktiv“ gesendet wird.
* **Sprachausgabe 1.1.2:** gemeinsames Modul und Abschnitt [ANSAGE] mit 157 Sätzen. Den Satz zu einem
  unbekannten Eintrag im Block der Sprachausgabe bringt jetzt das Modul mit; die eigene Umlenkung ist
  gestrichen (gleicher Wortlaut). Dazu aus dem Modul: Zeichenzahl bei kaputtem UTF-8 in Zeichen, die
  Meldung „Port abgewiesen“ nennt das Feld nicht mehr doppelt.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.1.16

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Statusübersicht über den Reitern** als Tabelle: Abruf (ohne Dienst, Minutencron), letzter Lauf,
  Zahl der eingerichteten und der erreichbaren Roboter, MQTT ein/aus. Nur Werte, die die Seite schon
  kennt; keine neue Abfrage. Die Kästen je Roboter darunter bleiben, wie sie sind.
* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.1.10

- **`ok` und die drei Meldetexte gehen nicht mehr retained hinaus.** `ok`
  („Roboter erreichbar") ist das Ergebnis der eigenen Abfrage, also eine
  Aussage des Plugins über sich selbst; zurückbehalten stand es nach einem
  Neustart von Broker oder Gateway auch dann auf 1, wenn der Minutenlauf
  längst nicht mehr lief. `fehlertext`, `ereignistext` und `meldung` sind
  meistens leer, und ein leerer Wert ersetzt einen zurückbehaltenen nicht:
  „Rad blockiert" stand nach dem Beheben weiter im Broker. Zurückbehalten
  gehen jetzt nur noch die Themen, die ausdrücklich in der Liste stehen
  (36 je Roboter); ein neues Thema geht flüchtig hinaus, bis jemand es
  einträgt. Bis 1.1.9 war es umgekehrt, 40 je Roboter.
- **Die Altwerte werden abgeräumt, und erst der Broker bestätigt es.** Der
  Minutenlauf fragt den Broker (mit den Zugangsdaten aus der LoxBerry-
  Einstellung), ob unter dem Präfix noch zurückbehaltene Werte früherer
  Fassungen stehen, löscht sie unmittelbar vor dem gültigen Wert und merkt
  sich das erst, wenn der Broker nichts mehr meldet. Ist der Broker nicht zu
  fragen, wird in jedem Lauf vor dem Senden gelöscht, ohne Merker.
- **Platzhalter gehen flüchtig hinaus.** Ist der Roboter nicht erreichbar,
  kommen in Loxone wie bisher Status 8 „unbekannt", Fehler 0 und -1 bei den
  Verbrauchsteilen an - Schwellwertschalter an `saugrobo/code` sehen den
  Ausfall weiter -, aber der Broker behält den letzten gemessenen Stand.
  Bis 1.1.9 gingen die Platzhalter retained über ihn hinweg. Dasselbe gilt,
  wenn nur Statistik, Gesamtwerte, Verbrauchsteile oder die Ereignisliste
  nicht zu lesen sind: dann gehen nur deren Themen flüchtig.
- **Sechs Themen zusätzlich unter der Langform** (`batterie`,
  `buerste_haupt`, `buerste_seite`, `dauer_gesamt`, `flaeche_gesamt`,
  `material_warn`), mit gleichem Wert und gleicher Retain-Regel wie `batt`,
  `bhaupt`, `bseite`, `dauerg`, `flaecheg`, `matwarn`. Bestehende
  Loxone-Vorlagen haben diese Namen abonniert; gesendet wurde bisher nur die
  Kurzform, dort kam also nichts an.
- **Die Deinstallation leert die zurückbehaltenen Themen** (Roboter 1 bis 9)
  und liest beim Broker nach. Bis 1.1.9 blieben sie stehen.
- **Aus einem ausgepackten Archiv wirkt nichts mehr auf die Anlage.** Der
  Minutenlauf, die Bibliothek und die Oberfläche nahmen bis 1.1.9 jede
  gefundene LoxBerry-Wurzel als die eigene, auch ohne
  `config/system/general.json`, und ohne Wurzel Pfade ab der
  Laufwerkswurzel (Sprachdateien, Bibliothek, Konfiguration). Die
  Installationsskripte warnen jetzt ohne Wurzel, statt zu handeln.
- **Die Sicherung wird nach Inhalt zurückgespielt.** Eine Zweitschrift ohne
  Aktionstoken (kaputt oder leer) wird nicht mehr kopiert und nicht mehr als
  „wiederhergestellt" gemeldet.
- **Das Update einer Zweitinstallation (`saugrobo_01`) räumt den
  Zwischenspeicher der ersten nicht mehr ab.**

Grenzen: nichts davon ist am Gerät gemessen. Nach einem Neustart von Broker
oder Gateway fehlen die flüchtigen Themen bis zum nächsten vollen Satz
(spätestens 30 Minuten). Ist der Broker nicht zu fragen, wiederholt sich die
Rückfrage in jedem Minutenlauf. Die Deinstallation leert nur unter dem
eingestellten Präfix; Themen unter einem früher eingestellten bleiben stehen.

## Neu in 1.1.9

- **Nach einem Upgrade steht im Installationsprotokoll keine Erstanleitung
  mehr.** Bis 1.1.8 endete es jedes Mal mit „Adresse der Valetudo-Oberfläche
  eintragen", auch über einer eben zurückgespielten Konfiguration. Jetzt
  erscheint die Anleitung nur, wenn `robo.json` danach keinen Roboter mit
  Adresse trägt (Erstinstallation oder gescheiterte Rückholung), sonst
  „Aktualisierung abgeschlossen, Einstellungen übernommen".

## Neu in 1.1.7

- **Nur Schreibweise.** Die Sprachdateien führten für sichtbare Zeichen
  noch HTML-Entitäten (`&mdash;`, `&auml;`, `&bdquo;`); jetzt stehen dort die
  Zeichen selbst — in dieser Fassung **6** Stück. Das ist der Hausbeschluss
  vom 14.08.2026: mit direkten Zeichen darf `htmlspecialchars` folgenlos
  zweimal laufen, und die Doppelmaskierung fällt als Fehlerklasse weg.
  `&nbsp;` und `&shy;` bleiben Entität (unsichtbares Zeichen im Quelltext ist
  eine Wartungsfalle), ebenso die bedeutungstragenden `&amp;`, `&lt;`, `&gt;`,
  `&quot;` und `&apos;`. **Am Verhalten ändert sich nichts.**

## Neu in 1.1.6

- **Die Ereignisliste wurde nie gelesen.** Das Plugin fragte sie unter
  `/api/v2/valetudo/events` ab. Am 07.09.2026 an einem echten Gerät gemessen
  (Roborock S5, Valetudo 2026.05.0): dieser Pfad antwortet **HTTP 404**; die
  Liste liegt unter `/api/v2/events`. Sichtbar wurde davon nichts — der
  Fehlerrumpf kam als Text zurück, `json_decode` machte `null` daraus, die
  Schleife lief nicht, und `EVENT` ging als **0** nach Loxone. Aus „ich kann
  die Liste nicht lesen" wurde lautlos „es gibt keine Ereignisse". Zur
  Messstunde stand im Gerät eine offene Meldung
  (`ConsumableDepletedValetudoEvent`, Sensoren fällig). Beide Pfade werden
  jetzt versucht, der gemessene zuerst; welcher trägt, merkt sich der Lauf.
  In beide Richtungen geeicht — gegen das echte Gerät (`/api/v2/events`, ein
  Ereignis) und gegen ein nachgestelltes älteres Valetudo, das nur den alten
  Pfad kennt (Rückfall greift, `dust_bin_full` wird gelesen). **Die Abfragen
  je Seitenaufbau bleiben gleich: neun vorher, neun nachher**, an einer
  zählenden Gegenstelle gemessen.

- **`EVENT=0` heißt jetzt auch, was es sagt.** Der Reiter *Test* führt eine
  neue Zeile „Ereignisliste lesbar". Ohne sie ist die Null eine Behauptung:
  „nichts los" und „nicht gelesen" sahen ein Jahr lang gleich aus. Die Zeile
  kostet keine zusätzliche Abfrage — sie liest den Zustand, der ohnehin schon
  geholt ist.

- **Ein Ereignis ließ sich gar nicht quittieren.** Die Wache in `?cmd=evquittieren`
  ließ nur `[A-Za-z0-9-]` durch. Eine echte Kennung heißt
  `consumable_depleted_cleaning_sensor` — mit Unterstrichen. Der Befehl hätte
  genau die Ereignisse abgewiesen, um die es geht.

- **Der Vorsatz der Anzeigenamen heißt wieder `Saugroboter:`.** 1.1.5 hatte
  `Robo:` eingeführt, aus einer Längenrechnung heraus. In der Anlage gemessen:
  dort heißen **31 von 31** Bausteinen dieser Linie „Saugroboter …", keiner
  „Robo …". Damit die Namen unter 40 Zeichen bleiben, heißen zwei Felder jetzt
  „Reinigung Fläche" und „Reinigung Dauer"; längster Anzeigename 36 Zeichen.
  **Titel und Adressen sind wieder byteweise unverändert** (52 + 165 harte
  Felder gegen 1.1.5) — ein erneuter Import legt keine doppelten Bausteine an.

## Neu in 1.1.5

- **Das Auswahlfeld zeichnet seinen Pfeil selbst.** Bis 1.1.4 kam er von der
  Oberfläche des LoxBerry. Am 05.09.2026 am Gerät gemessen (LoxBerry 4.0.0.15,
  `system/css/components.css`): deren Regel `.lb-content select`
  gibt es erst seit der neuen Oberfläche, und jede eigene Feldregel mit der
  Kurzform `background:` löscht sie wieder. Darauf soll sich eine
  Plugin-Oberfläche nicht verlassen (`Regeln/04`).

- **Die Vorlagen tragen jetzt Anzeigenamen, keine Erklärungen.** Was in einer
  Importvorlage als `Comment` steht, wird in Loxone Config zum **Anzeigenamen**
  des Bausteins — nicht zur Dokumentation. In 1.1.4 war das für die
  Eingangsvorlage schon berichtigt, für die Vorlage der **Steuerbefehle**
  nicht: die Linie hat zwei Vorlagen, und nur eine war umgebaut. Dort standen
  ganze Sätze als Bausteinname, der längste mit **98 Zeichen**
  („Verbrauchsteil zuruecksetzen (filter/main, brush/main, …)"). Jetzt trägt
  jeder Befehl einen kurzen Namen — längster **25 Zeichen**, in der
  Eingangsvorlage 34. Die ausführliche Erklärung bleibt, wo sie hingehört:
  in der Tabelle im Reiter *Einbindung in Loxone*. Eine Quelle, zwei Spalten.

- **Ein Vorsatz vor jedem Anzeigenamen** (`Robo:` bzw. `Robo 2:` beim zweiten
  Gerät). In der Bausteinsuche von Loxone fehlt der Geräteknoten; ohne Vorsatz
  hieß der Baustein für die Statuszahl schlicht „Status" — und so heißt in
  dieser Anlage bereits ein anderer Baustein (gemessen am 06.09.2026 gegen die
  Strukturdatei des Miniservers: 629 Anzeigenamen, ein Treffer, nach dem Umbau
  keiner).

- **Umlaute in beiden Vorlagen.** 18 ASCII-Umschriften waren in Loxone
  sichtbar geworden („Hauptbuerste Rest", „Saugstaerke", „Staubbehaelter").
  Sie standen nicht in den Sprachdateien, sondern in der Feld- und
  Befehlstabelle des Plugins — `umschrift_pruefen.py` sieht nur die
  Sprachdateien und war deshalb still; gefunden hat sie `vorlagen_pruefen.py`
  an der fertigen Vorlage. ASCII bleiben
  ausdrücklich die **Titel** (`ROBO_BHAUPT`, `ROBO_RAEDER`) — das sind Namen
  in der Anlage, keine Texte.

**Titel und Adressen sind byteweise unverändert geblieben** (52 + 165 harte
Felder nachgemessen). Wer die Vorlage erneut einliest, bekommt deshalb keine
doppelten Bausteine; geändert hat sich nur, wie sie heißen.

## Neu in 1.1.4

Ein Durchgang aus dreizehn nachgemessenen Befunden. Vier davon wogen schwer,
und alle vier betrafen Dinge, die das Plugin von sich behauptete, ohne sie zu
tun.

**Eine beschädigte `robo.json` riss bis 1.1.3 die Sicherungskopie mit.**
`json_decode(…) ?: array()` machte aus einer abgeschnittenen Datei
stillschweigend eine leere; die Oberfläche sah ein leeres Aktionstoken, erzeugte
ein neues und schrieb Werkseinstellungen in die Konfiguration **und in die
Zweitschrift**. Ein einziger Seitenaufruf genügte, und weder eine
Protokollzeile noch eine Meldung sagte etwas. Jetzt werden vier Lagen
auseinandergehalten — Datei fehlt, Datei leer, Datei `{}`, **ungültiges JSON**;
die beschädigte Datei wird als `robo.json.kaputt` beiseitegelegt, die
Zweitschrift wird nach ihrem **Inhalt** beurteilt (trägt sie ein Aktionstoken?)
statt nach der Form, und der Reiter Test meldet den **zuerst** gesehenen
Zustand, nicht den geheilten.

**Der unangemeldete Endpunkt legte die Konfiguration doch an.** `?cmd=` ohne
Token tat richtig nichts — der Leseweg, also der Weg, den Loxone bei jeder
Abfrage geht, stellte `robo.json` aus der Zweitschrift wieder her. Statt eines
Parameters, den man an einer Aufrufstelle vergessen kann, gibt es jetzt einen
Schalter für den ganzen Prozess.

**Ein Schlüsselname aus einer eingespielten Sicherungsdatei landete roh in der
Admin-Seite.** Die Datei wurde korrekt abgelehnt, die Auszeichnung darin wirkte
trotzdem — auf derselben Seite, auf der das Aktionstoken steht. Fremde
Schlüssel werden jetzt maskiert, bevor sie in eine Meldung geraten.

**Kein einziges MQTT-Thema war retained.** Nach einem Neustart des Miniservers
oder des Gateways stand in Loxone nichts, bis sich die Signatur änderte — im
Grenzfall eine halbe Stunde. Jetzt gehen die Zustandsthemen retained hinaus,
der Batteriestand und die Zeitfenster `ann`/`ptest` bewusst nicht, das
Lebenszeichen nie. Die Themenliste im Reiter MQTT nennt je Thema, ob es
retained ist.

Dazu:

* **`?refresh=1` ist tokenpflichtig.** Es übergeht den Zwischenspeicher, den
  die Vorgaben „Status-Cache (schützt den Roboter)" nennen; bis 1.1.3 konnte
  jedes Gerät im Netz diesen Schutz ohne Token beliebig oft abschalten.
  Abfragen bleiben offen — ohne Token gibt es den zwischengespeicherten Stand.
* **`ro_config_speichern()` prüft jetzt die Werte**, nicht nur ihre Form. Bis
  1.1.3 rutschten `cache_sec="abc"` und `warn_hours=99999` durch, wanderten in
  die Zweitschrift und überlebten jedes Upgrade — während dieselbe Datei beim
  Zurückspielen abgelehnt worden wäre.
* **Die Nicht-stören-Zeit wird abgewiesen statt zurechtgebogen.**
  `?cmd=ruhezeit&p=29:30-07:00` meldete `OK=1` und stellte am Gerät 23:30 ein.
* **Eine ungültige Roboteradresse verwirft nicht mehr das ganze Formular.** Sie
  wurde gemeldet mit „der bisherige Eintrag bleibt stehen" — gespeichert wurde
  in Wahrheit gar nichts, auch nicht die übrigen Änderungen.
* **Die Gerätenummer ist jetzt eine Adresse** und steht in der Konfiguration.
  Wer die erste Adresse leerte, bekam bis 1.1.3 für `&dev=1` den zweiten
  Roboter; stand die erste Zeile schon leer da, ging beim nächsten Speichern
  dessen Valetudo-Kennwort still verloren. Fehlt die Nummer, gilt die bisherige
  Zählung — bestehende Anlagen behalten ihre Zuordnung.
* **Über MQTT trug Roboter 2 die Meldeflags von Roboter 1** (`ann`, `audio`,
  `push`, `ptest`). Der HTTP-Weg war richtig.
* **Die Themenliste nannte zwei Themen, die es nie gab** (`…/alter`,
  `…/zaehler`). Liste und Sender lesen jetzt dieselbe Stelle, und der Reiter
  Test hält sie gegeneinander.
* **Die Reiterleiste steht ausgeschrieben**, und der Reiter Test prüft die
  Übereinstimmung von Leiste, Bereichen und Positivliste wirklich nach — der
  Kommentar behauptete das bis 1.1.3, die Prüfung gab es nicht.
* **`?selftest=1` nennt wieder eine Fassung.** Die beiden Rückfallpfade zeigten
  auf eine `plugin.cfg`, die es installiert gar nicht gibt; gelesen wird jetzt
  die Plugin-Datenbank des Kerns.
* **Der Zeitpunkt der letzten Reinigung überlebt ein Update.**
  `data/plugins/<ordner>/last_*.json` wird mitgesichert.
* **Die Loxone-Vorlage trägt kurze Kachelnamen** statt ganzer Sätze. Der
  `Comment` wird in Loxone Config zum Anzeigenamen; `ROBO_CODE` hieß bisher
  „Statuszahl: 0 Ladestation, 1 bereit, 2 reinigt, …".
* **`robo.json` und die Zweitschrift stehen auf 0600** statt 0640. Am Kern
  nachgemessen: Konfigordner, Cron und Apache laufen alle als `loxberry`.
* Zwei Prüfzeilen urteilten falsch: „Alle Verbrauchsteile bekannt" meldete
  einen Haken über eine leere Menge, und ein seit Stunden stehender Cron bekam
  einen Strich („nicht feststellbar") statt eines Kreuzes.
* Die Fehlerausgabe der Schale steht in einer eigenen `cron.log` neben dem
  Plugin-Protokoll; `postupgrade.sh` meldet die Neuerungen dieser Fassung statt
  derer von 1.1.0; die Deinstallation räumt die Rückfall-Protokolldatei mit ab.

**Am Gerät ist weiterhin nichts gemessen.** Die Valetudo-Schnittstelle ist am
Quelltext von `Hypfer/Valetudo` belegt und gegen eine Attrappe gefahren; die
Aussagen zum MQTT-Gateway, zum Installer, zum Cron-Benutzer und zu den Rechten
sind am Quelltext des LoxBerry-Kerns nachgemessen (Zweig `master`, 05.09.2026).

## Neu in 1.1.3

Die Tabelle mit dem einzutragenden Abo steht jetzt **immer** — die Bedingung
`if ($rb_gwf < 2)` ist entfallen, die Themengruppe ist also auch unter
Gateway V2 ablesbar. Dazu in beiden Sprachdateien: HTML-Entitäten durch die
Zeichen selbst ersetzt, `H_ABO` und `EINZUTRAGEN` klarer benannt.

## Neu in 1.1.2

Ein Escape-Fehler in der Oberfläche.

## Neu in 1.1.1

Sammeldurchgang ohne eigene Neuerung an dieser Linie.

## Neu in 1.1.0

Diese Fassung ist zur Hälfte eine Reparatur. Für sie ist zum ersten Mal der
**Quelltext von Valetudo selbst** gelesen worden (Hypfer/Valetudo, Zweig
`master`, 678 Dateien) statt Angaben aus zweiter Hand zu übernehmen — und
dabei kam heraus, dass zwei beworbene Befehle nie funktioniert haben und die
wichtigste Zahl des Wartungsteils um den Faktor 60 danebenlag.

### Was nicht funktioniert hat

**`?cmd=fan` antwortete HTTP 404.** Das Plugin schickte
`PUT .../FanSpeedControlCapability` mit `{"name":"max"}`. Valetudo hängt an
diese Fähigkeit den `PresetSelectionCapabilityRouter`, und der kennt nur
`GET /presets` und `PUT /preset` — ein PUT auf die Wurzel trifft keine Route.
Richtig ist `PUT .../FanSpeedControlCapability/preset`. Gegen eine Attrappe
gemessen, deren Routen eins zu eins aus dem Valetudo-Quelltext übernommen
sind: vorher 404, nachher 200.

**`?cmd=goto` antwortete HTTP 400.** Gesendet wurde
`{"action":"goto","goToLocationId":"<id>"}`. Der Schlüssel `goToLocationId`
kommt im gesamten Valetudo-Quelltext nicht vor; der Router verlangt
`coordinates` mit `x` und `y`. Gespeicherte Positionen gab es bis zum
15.04.2022 (`feat!: Remove ZonePresets and GoToLocationPresets`), und selbst
damals lautete die Route anders. Diese Befehlsform hat also zu **keiner**
Valetudo-Fassung gepasst. Der Befehl nimmt jetzt Kartenkoordinaten:
`?cmd=goto&p=2500,1800`.

**Das Verbrauchsmaterial kam in Minuten und war als Stunden beschriftet.**
Valetudo liefert je Teil `remaining: {value, unit}`, und `unit` ist `minutes`
oder `percent`. Gemessen an der Gestalt, die Valetudos Roborock-Umsetzung mit
einer Ultra-Station liefert:

| Valetudo liefert | 1.0.14 machte daraus |
|---|---|
| `brush/main` 18000 min = 300 h | `BHAUPT = 18000 h` |
| `brush/side_right` 12000 min = 200 h | `BSEITE = 87 h` — das war die **Dock**-Bürste in Prozent |
| `filter/main` 9000 min = 150 h | `FILTER = 64 h` — das war der **Dock**-Filter in Prozent |
| `cleaning/sensor` 1800 min = 30 h | `SENSOR = -1` — nie geliefert |

Vier Fehler in vier Zeilen: der Faktor 60 fehlte; `sensor` ist ein *subType*,
der Typ heißt `cleaning`; die Prozentwerte der Station überschrieben die
Minutenwerte des Roboters; und `MaxVal="10000"` in der Loxone-Vorlage klemmte
die 18 000 zusätzlich ab. Die Wartungswarnung `MATWARN` war damit praktisch
tot. Jetzt wird die Einheit mitgelesen, Typ **und** Untertyp ausgewertet, und
die Teile der Station haben eigene Felder. Was die Zuordnung nicht kennt, wird
nicht verschluckt, sondern im Reiter Test genannt.

**`FEHLER` war nie ein Fehlercode.** Gelesen wurde `metaData.error_code`; das
`metaData` der `StatusStateAttribute` trägt in ganz Valetudo genau zwei
Schlüssel, `zoned` und `segment_cleaning`. `FEHLER` war deshalb immer 0 oder 1,
während die Vorlage ihn als 0…10000 beschrieb. Die richtige Quelle ist
`error.vendorErrorCode`; dazu kommen `FSTUFE` (Schwere) und `FTEIL`
(betroffenes Teil).

**Der Knopf „Einstellungen sichern“ lieferte keine Datei.** Der Block stand
hinter `LBWeb::lbheader()`, der Seitenkopf war also schon geschrieben, und
`header('Content-Type: application/json')` kam zu spät. Gemessen mit PHP 8.4
gegen eine SDK-Attrappe, deren `lbheader()` wirklich ausgibt: zwei Warnungen
`Cannot modify header information` und ein Rumpf aus Seitenkopf plus JSON. Am
PHP-CLI ist der Fehler unsichtbar — `header()` ist dort wirkungslos —, weshalb
alle drei Hauswerkzeuge für die Sicherung grün meldeten. Die Reihenfolge in
`index.php` ist jetzt Bauvorschrift: Bibliothek, Konfiguration, Wachposten,
Reiterwahl, **alle Handler samt Downloads**, dann erst `lbheader()`.

**Und das Zurückspielen machte sich selbst rückgängig.** Die Seite zeichnete
sich danach aus einer Variablen, die 92 Zeilen vor dem Handler gelesen worden
war: der Anwender sah seine alten Werte, drückte „Speichern“ — und der
Speicherzweig schrieb sie zurück. Dazu wurde die Sicherungskopie
`<ordner>.backup.json` nicht nachgezogen und der Zwischenspeicher nicht
geleert. Alles drei ist behoben; `ro_config_speichern()` erledigt es an einer
Stelle.

**Die eigene Sicherung wurde abgelehnt**, wenn die Anlage aus der
Einzel-IP-Fassung hochgezogen war: der Altschlüssel `ip` blieb in der
Konfiguration, wanderte in die Datei — und die Leseseite kannte ihn nicht.
Der Schlüssel wird jetzt bei der Migration entfernt, die Datei wird aus den
Vorgaben gesiebt, und ein lesbarer Kopf (`_hinweis`, `_stand`, `_fassung`)
wird beim Lesen übergangen statt beanstandet.

**Die Sicherung prüfte nur Schlüssel, keine Werte.** Gemessen gingen
`robots="kein Feld"`, `cache_sec="abc"`, `tts=null` und `notify=5` mit null
Beanstandungen durch. Und weil `ro_mqtt_publish()` zwar den Wert säuberte, aber
nicht das **Thema**, ließ sich über eine präparierte Sicherung eine zweite
`publish`-Zeile in jedes UDP-Datagramm einschleusen. Jetzt prüfen zwei Wachen
jeden Wert gegen dieselbe Positivliste, die auch das Formular benutzt, und der
Themenpräfix wird gesäubert.

### Was dazugekommen ist

- **Valetudo-Ereignisse.** `EVENT` (Anzahl), `EVTYP` (Art) und `EVMUELL`
  (Staubbehälter voll). Valetudo führt eine Ereignisliste — Staubbehälter voll,
  Verbrauchsteil aufgebraucht, Wischmodul prüfen, Störung —, die das Plugin
  bisher gar nicht angesehen hat. Mit `?cmd=evquittieren` lässt sich ein
  Ereignis vom Loxone-Taster aus wegdrücken.
- **Anbauteile und Ladestation.** `BEHAELTER`, `WASSERTANK`, `WISCHER`, `DOCK`.
  Alle vier stecken schon in der Antwort, die das Plugin ohnehin holt, und
  wurden bisher weggeworfen — sie kosten keinen zusätzlichen Abruf. „Roboter
  startet, aber der Staubbehälter ist raus“ ist damit in Loxone erkennbar.
- **Stufen lesen und setzen.** `SAUGST`, `WASSER`, `MODUS`; dazu `?cmd=wasser`
  und `?cmd=modus`. Bisher ließ sich die Saugstufe (theoretisch) setzen, aber
  nicht ablesen.
- **Verbrauchsmaterial zurücksetzen** — fünf Knöpfe im Reiter Test und
  `?cmd=reset&p=filter/main`. Bisher musste man dafür in Valetudos Oberfläche
  wechseln.
- **Absaugstation und Wischstation von Hand auslösen** — `?cmd=absaugen`,
  `?cmd=wischwaschen`, `?cmd=wischtrocknen`. „Absaugen, aber nicht nachts“ ist
  damit eine Loxone-Schaltuhr.
- **Nicht-stören-Zeit** — `?cmd=ruhezeit&p=22:00-07:00` bzw. `p=aus`.
- **Zonenreinigung** — `?cmd=zone&p=X1,Y1,X2,Y2`.
- **Anmeldung an Valetudo.** Zwei Felder je Roboter. Wer in Valetudo HTTP Basic
  Auth einschaltet, verlor das Plugin bisher kommentarlos.
- **Lebenszeichen.** `ALTER`, `ZAEHLER` und über MQTT `status/ok`, `status/ts`,
  `status/zaehler`. Ein virtueller Eingang behält seinen letzten Wert; fällt der
  Cron aus, steht in Loxone weiter „in der Ladestation, 100 %“. Das ist keine
  fehlende Auskunft, sondern eine Falschaussage.
- **Selbstprüfung** im Reiter Test — Haken, Kreuz, Strich. Sie beantwortet ohne
  Loxone, ob die Einrichtung trägt: Gerät erreichbar, Modell und
  Valetudo-Fassung, welche Fähigkeiten das Gerät meldet, ob der Cron läuft, ob
  die Konfiguration vollständig ist, ob jeder Suchtext genau einmal trifft.
- **Steckbrief und Fähigkeitsliste.** `GET /api/v2/robot`,
  `/api/v2/valetudo/version` und `/api/v2/robot/capabilities`. Die Oberfläche
  zeigt jetzt, was *dieses* Gerät kann — was fehlt, kann es nicht, und der
  Fehler liegt dann nicht beim Anwender.
- **Der Abo-Hinweis für das MQTT-Gateway.** Das Plugin liest
  `Mqtt.Gatewayversion` und zeigt den Satz, der zur installierten Fassung passt.
  Unter **V1** muss das Abo von Hand eingetragen werden, sonst kommt am
  Miniserver nichts an — bisher stand dazu **gar nichts** in der Oberfläche.
  Ist die Fassung nicht lesbar, werden beide Fälle genannt und keiner behauptet.
- **Wachposten gegen fremde Absender.** Alle handelnden Formulare tragen ein
  Merkmal, das aus dem Aktionstoken abgeleitet ist. Bisher genügte ein fremdes
  Formular im Browser eines angemeldeten Bedieners, um mit „Neues Token
  erzeugen“ sämtliche Loxone-Adressen unbrauchbar zu machen.
- **Ein Suchtext, eine Stelle.** `ro_check()` liefert `\i;NAME=\i\v` mit
  führendem Semikolon. Das war bisher folgenlos — kein Feldnamenpaar
  kollidierte —, mit den neuen Feldern wäre es das nicht mehr: `FILTER=` träfe
  zuerst in `DOCKFILTER=` und `BEHAELTER=` in `DOCKBEHAELTER=`.

### Kleineres, aber nicht folgenlos

- Der **unangemeldete Endpunkt legt nichts mehr an.** Gemessen: eine einzige
  tokenlose Anfrage `?cmd=start` erzeugte den Konfigordner samt `robo.json`,
  weil die Tokenprüfung die Konfiguration aus der Sicherungskopie
  wiederherstellte.
- `?p=` wird gegen ein enges Muster geprüft. Ein Zeilenumbruch darin ging
  bisher bis ins Protokoll durch und erzeugte dort einen frei erfundenen, echt
  aussehenden Eintrag.
- `?json=1` liefert jetzt auch `audio` und `push` — der dritte Weg war beim
  Zusammenführen in 1.0.13 übersehen worden.
- Die **Raumliste wird zwischengespeichert** und respektiert den Stumm-Merker.
  Bisher kostete `?json=1` gegen einen stummen Roboter jedes Mal 2,1 s, ohne
  Token und ohne Ende wiederholbar; mit `&dev=2` waren es 4,2 s.
- `socket_create()` ist durch `stream_socket_client()` ersetzt. Ohne die
  Erweiterung `sockets` starb der Cron mit `Call to undefined function`,
  Rückgabewert 255 — und weil er nach `/dev/null` schreibt, sah das niemand.
- Der Zwischenspeicher heißt jetzt `/tmp/<ordner>` statt fest `/tmp/saugrobo`.
  Zwei Installationen teilten sich sonst `cron.lock` — dann lief je Minute nur
  **eine** von beiden.
- Die **MQTT-Signatur** trägt alle Werte. Bisher blieben das Ende eines
  Ladevorgangs, jede Änderung am Verbrauchsmaterial und die Dauer der letzten
  Reinigung bis zum halbstündlichen Lebenszeichen liegen.
- Fehlermeldungen und Erfolgsmeldungen sind getrennt. Eine abgelehnte Sicherung
  erschien bisher in einem **grünen** Kasten, und die Auszeichnung des Wortes
  „nicht“ stand als sichtbares `<b>`-Markup da.
- `.sm-warnung` ist im Stilblock definiert. Ausgerechnet der Satz, dass die
  Sicherungsdatei ein Geheimnis trägt, stand bisher als nackter Fließtext da.
- Der Sicherungsblock liegt im Reiter Einstellungen. Bisher stand er außerhalb
  jeder Reiterfläche und erschien damit auf **jedem** Reiter.
- Eine falsche Adresse beim zweiten Roboter verwirft nicht mehr die ganze
  Eingabe.
- Die Upgrade-Skripte benutzen das **sechste** Argument. `$1` ist laut
  `plugininstall.pl` eine zehnstellige Zufallskennung, kein Pfad.
- `postinstall.sh` meldet `<FAIL>` und bricht ab, wenn es nichts anlegen kann,
  statt `<OK>` zu melden. `robo.json` bekommt `640` — dort steht das
  Aktionstoken.
- `cron.01min` verschluckt die Fehlerausgabe nicht mehr, sondern schreibt sie
  ins Protokoll des Plugins.

> **Nach dem Update:** Die Loxone-Vorlage gehört **neu erzeugt und eingelesen**.
> Einheiten und Grenzen der Verbrauchsmaterial-Felder haben sich geändert, und
> es sind Felder dazugekommen. Wer nur einen Teil braucht, setzt im Reiter
> „Einbindung in Loxone“ den Haken *nur Felder, die dieser Roboter gerade
> liefert*.

> **Was nicht gemessen ist:** Zum Zeitpunkt des Umbaus stand kein Valetudo-Gerät
> zur Verfügung. Alle Aussagen über die Schnittstelle sind am Quelltext von
> Valetudo belegt und gegen eine daraus abgeleitete Attrappe gefahren — das ist
> die Umsetzung selbst, aber kein Gerät. Die Befehle `absaugen`,
> `wischwaschen`, `wischtrocknen`, `ruhezeit`, `zone` und `evquittieren` sowie
> die neuen Lesefelder sind **am Gerät noch nicht bestätigt**.

## Neu in 1.0.13

**Der MQTT-Weg liefert jetzt alles, was der HTTP-Weg liefert.** Bisher
veröffentlichte das Plugin über MQTT 16 Werte, über HTTP aber 20: es fehlten
die vier Melde-Merker `ann` (Meldefenster), `audio` und `push` (Freigaben aus
der Konfiguration) sowie `ptest` (Test-Push). Wer auf MQTT umstellte, verlor
damit genau die Werte, mit denen sich Ansage und Pushnachricht im Miniserver
steuern und **prüfen** lassen — der Test-Push löste über MQTT schlicht nicht
mehr aus.

Drei Änderungen, damit das wirklich wirkt:

- Die vier Merker kommen aus **einer** Funktion (`ro_meldeflags()`), die
  beide Wege benutzen. HTTP und MQTT können nicht mehr auseinanderlaufen.
- Sie stehen jetzt auch in der **Signatur** des Cron-Laufs. Ohne das wären
  sie zwar in der Nachricht gewesen, die Nachricht aber nicht verschickt
  worden: `ann` und `ptest` ändern sich allein durch Zeitablauf, nicht durch
  einen Zustandswechsel — ein gesetzter `ptest` wäre bis zum halbstündlichen
  Lebenszeichen liegengeblieben, sein Fenster ist aber nur fünf Minuten breit.
- `?ptest=1&token=…` veröffentlicht **sofort**, statt bis zu eine Minute auf
  den nächsten Cron-Lauf zu warten. Ein Test, der erst eine Minute später
  wirkt, sieht aus wie ein Test, der nicht wirkt.

## Neu in 1.0.12

**Token pruefbar, ohne etwas auszuloesen.** Neuer Aufruf
`?selftest=1&token=…` — antwortet `SELFTEST;OK=1;TOKEN=OK` beziehungsweise
HTTP 403 mit `SELFTEST;OK=0;ERR=TOKEN`. Es wird dabei nichts geschaltet und
nichts angefahren. Hausstandard fuer alle Aktionsendpunkte.

## Neu in 1.1.15

Sprachausgabe in der Hausform aller Plugins (Entscheidung 40, Stufe 2) mit dem gemeinsamen Sprachmodul 1.1.1.
Gemessen unter PHP 7.4 und 8.5 gegen Attrappen (Music Server, Alexa-NG, Chromecast 4 Lox NG); nicht am Gerät,
nicht an einem echten Lautsprecher.

* **Ab Werk unverändert:** angesagt wird nur mit dem Haken „Audioausgabe aktiv“ (ab Werk aus); Ausgabeart
  Loxone Music Server; dieselben sechs Ausgabearten wie bisher. Gespeicherte Einstellungen bleiben.
* **Abschnitt Sprachausgabe im Reiter Einstellungen** in der gemeinsamen Form: dieselben Felder und Texte wie
  in den anderen Plugins, die Felder der gewählten Ausgabeart werden eingeblendet. Eine Beanstandung markiert
  das Feld, behält die Eingabe und speichert nichts.
* **Adresse des Music Servers und eigene Adressvorlage müssen im Heimnetz liegen** (private Adressen, Namen
  ohne Punkt oder auf `.local`, `.lan`, `.home`, `.fritz.box`, `.home.arpa`, `.internal`, `.intranet`,
  `.intern`) – beim Speichern, beim Zurückspielen einer Sicherung und vor jedem Senden. Eine Adresse im
  Internet würde den Ansagetext hinaustragen.
* **Strengere Prüfung:** Sprache zwei Buchstaben, Zonen als Zahlen durch Komma (je wahlweise `~Lautstärke`
  1 bis 100), Lautstärke für Alexa-NG und Google leer oder 1 bis 100 (0 wäre stumm und gälte als gesprochen),
  Vorlage höchstens 500 Zeichen.
* **Testansage** (Reiter Test) über die gemeinsame Sprachausgabe; Neuladen der Seite spricht nicht erneut.
  Der Satz ist jetzt der gemeinsame Testsatz der Sprachausgabe.
* **Reiter Test:** eine Zeile „Ist die Sprachausgabe eingerichtet?“ für alle Ausgabearten (bisher je eine für
  Alexa-NG und Google). Alexa-NG und Chromecast 4 Lox NG werden nur bei geöffnetem Reiter gefragt, ohne dass
  dort etwas gesprochen wird; der Music Server nie.
* **Protokoll:** eine Ansage steht als Kurzzeile darin (Ausgabeart, Ergebnis, Zeichenzahl, HTTP-Code) – nie
  der Text, nie ein Token. Die Zeile „Meldung:“ nennt jetzt nur die Anlässe (fertig, Fehler, Ereignis,
  Material) und die Länge: der Satz ist zugleich der Ansagetext. Er steht weiter unter `<praefix>/meldung`
  und im Feld `meldung` von `robo.php` – dort ist er die Meldung selbst.
* Ein Netzfehler zur Gegenstelle nennt seinen Text.
* Die Einstellungen bekommen zwei Felder `tts.sonos_zone` und `tts.sonos_laut` mit Vorgabewerten (Sonos4Lox
  bot dieses Plugin damals noch nicht an). Eine Sicherung aus 1.1.14 und älter wird angenommen.

**In Loxone:** nichts zu tun.

## Was 1.1.14 behebt

Gemeinsame Sprachausgabe (Entscheidung 40, Stufe 1).
Gemessen gegen Attrappen (Music Server, Alexa-NG,
Chromecast 4 Lox NG) unter PHP 7.4 und 8.5 (Windows) und PHP 8.3 mit und ohne curl (WSL), dazu die Oberfläche unter
PHP 7.4 und 8.5. Nicht am Gerät, nicht an einem echten Lautsprecher.

* **Ansagen laufen über die gemeinsame Sprachausgabe des Hauses** (`webfrontend/html/sprachausgabe.php`, Fassung
  1.0.2, in jedem Plugin mit Sprachausgabe dieselbe Datei). Einstellungen, Formular, Texte, Reiter Test und
  Sicherungsdatei bleiben, wie sie sind; eine Sicherung älterer Fassungen lässt sich weiter zurückspielen.
* Das Protokoll nannte vom Ansagetext schon bisher nur die Länge; daran ändert sich nichts.
* **Music Server und eigene Vorlage:** Eine Umleitung (HTTP 3xx) wird nicht mehr verfolgt. Bisher zählte die Antwort
  des Umleitungsziels; jetzt gilt die Umleitung selbst als Fehlschlag. Als gesendet gilt weiter nur eine Antwort
  2xx, die Wartezeit bleibt 10 s.
* **Alexa-NG und Google-Lautsprecher:** dieselben Antworten, Meldungen und Wartezeit 10 s. Berichtigt: Bricht die
  Antwort von Alexa-NG mitten im Rumpf ab, gilt die Ansage jetzt als nicht gesendet (Zeitüberschreitung nach 10 s);
  bisher wurde der halbe Rumpf „SPRECHEN;OK=1“ als gesendet gewertet.
* **Webport:** Ein Eintrag in `general.json` mit Zeichen hinter der Zahl (z. B. `8080abc`) gilt jetzt als ungültig,
  dann wird Port 80 benutzt (bisher 8080).

**In Loxone:** nichts zu tun.

## Was 1.1.13 behebt

Baustein-Liste zum Nachbauen (Nachzug B: X-8, Hausregel A4).
Gemessen mit der gerenderten Oberfläche unter PHP 7.4 und 8.5 gegen die mitgelieferten Vorlagen; nicht am Gerät.

* **Baustein-Liste zum Nachbauen:** Schritt 4 im Reiter „Einbindung in Loxone“ ist jetzt EINE nummerierte Liste
  (# | Baustein | Name | Parameter | Eingänge verbinden mit) mit 32 Zeilen statt drei Teiltabellen mit Kurzmarken
  (S1…S7, U1…U4, O1). Neu vorne: der virtuelle HTTP-Eingang und der virtuelle Ausgang samt allen 41 bzw. 17 Befehlen –
  Titel, Adressen und Befehle so, wie die beiden Vorlagen-Knöpfe sie erzeugen (aus denselben Funktionen gelesen).
  Jede Analoganzeige hat eine eigene Zeile; „Saugen freigeben“ (drei Bedingungen) ist jetzt eine Kaskade aus zwei UND;
  die drei Steuerbefehle Start, Home und Absaugen stehen als eigene Zeilen mit ihrer Quelle.
* **In Loxone:** nichts zu tun. Wer nach der alten Liste gebaut hat, hat dieselben Bausteine; nur das UND „Saugen
  freigeben“ mit drei Eingängen sollte nach der neuen Liste auf zwei UND aufgeteilt werden.

## Was 1.1.12 behebt

Ansage-3: Ausgabe über Google-Lautsprecher. Gemessen an einer Attrappe und am echten Endpunkt aus Chromecast 4 Lox NG 1.3.15 (Dienst-Attrappe) unter PHP 7.4 und 8.5; die Ausgabe über Alexa NG und alle übrigen Ausgabearten messen vorher = nachher gleich. Nicht am Gerät, nicht an echten Lautsprechern.

* **Neue Ausgabeart „Google-Lautsprecher (Chromecast 4 Lox NG)“** für die Ansagen des Saugroboters, ab Werk nicht gewählt. Voraussetzung ist das Plugin [Chromecast 4 Lox NG](https://github.com/timanders22/LoxBerry-Plugin-Chromecast4lox) ab 1.3.15 mit eingeschalteter „Sprachausgabe für andere Plugins“.
* Eigenes **Sprechtoken** (getrennt vom Alexa-NG-Token), wahlweise Lautsprecher (leer = Standardgerät) und Lautstärke (leer = Ansagelautstärke des Chromecast-Plugins). Das Token wird wie ein Kennwort behandelt: nie angezeigt, nie in einer Adresse oder im Protokoll, nicht in „Einstellungen sichern“; eine Sicherung mit Token wird abgewiesen, beim Zurückspielen bleibt das hinterlegte.
* Als gesendet gilt nur HTTP 200 mit `SPRECHEN;OK=1`. Bei einem Ausfall (Plugin fehlt oder zu alt, Sprachausgabe dort aus, Dienst aus, kein Lautsprecher verbunden, falsches Token) entfällt die Ansage – kein Wiederholen, kein Wechsel auf einen anderen Lautsprecher. Protokoll und Reiter Test nennen HTTP-Code und Grund.
* Reiter Test: neue Zeile „Antwortet Chromecast 4 Lox NG, passt das Sprechtoken?“ (nur bei geöffnetem Reiter); der Knopf „Testansage sprechen“ zeigt bei Google die Antwortzeile.
* Bei dieser Ausgabeart steht vom Ansagetext nur seine Länge im Protokoll.

## Was 1.1.11 behebt

Durchgang mit vier Prüfern (Befunde: `Pruefung-Durchgang-2026-09-29/Saugroboter-Valetudo_BEFUNDE_UND_VERBESSERUNGEN.md`, Entscheidungen 1, 8, 16, 19, 26 und 28).
Gemessen mit Attrappen für Valetudo, Broker und Alexa-NG unter PHP 7.4, 8.3, 8.4 und 8.5; nicht am Roboter.

* **Ausfall:** Antwortet der Roboter nicht, bleiben die letzten Messwerte stehen
  (`OK=0`, `CODE=8`); bisher fielen Akku, Filter usw. auf 0 bzw. −1. Logik auf
  diese Werte bitte mit `OK` verknüpfen. Eine einzelne langsame Nebenabfrage meldet
  den Roboter nicht mehr als „nicht erreichbar“; die Meldung „fertig“ geht über eine
  kurze Funkpause nicht mehr verloren.
* **Befehlsbremse:** Gleiche Sollwerte (Saugkraft, Wasser, Modus, Ruhezeit) gehen
  innerhalb von 60 s nur einmal hinaus (`UNVERAENDERT=1`); Start, Stopp, Pause,
  Heim und Raumaufträge immer.
* **Neue Ausgabeart „Alexa-NG“** für Ansagen (ab Werk nicht gewählt) mit Knopf
  „Testansage“. Eine Ansage gilt nur bei Erfolg als gesprochen; im Protokoll steht
  nur ihre Länge.
* **Speichern:** Bei einer Beanstandung wird nichts gespeichert, die Eingaben kommen
  markiert zurück, nichts wird still verbogen; F5 erzeugt kein zweites Token.
  „Einstellungen sichern“ warnt; Sicherungen werden nach Typ geprüft, ein leeres
  Token behält das geltende.
* **Neuinstallation:** Eine alte Zweitschrift wird nach `.alt` gelegt statt
  eingespielt; beim Update gewinnt die Sicherung dieses Laufs.
* **MQTT:** nur Änderungen, voller Satz alle 30 Minuten, 5 ms Abstand; Abräumen nach
  Präfixwechsel, „MQTT aus“ und ausgetragenem Roboter; die Abodatei wird mitgeliefert
  und nachgeführt.
* PHP 8.5: keine Verfallsmeldung mehr; Reiter Test mit Pflichtzeilen und vollen
  Adressen; englische Oberfläche vollständig übersetzt.

## Was 1.0.5 behebt

Nur eine Richtigstellung, kein Code. In 1.0.4 stand, der 404 beim Abruf der
`prerelease.cfg` komme daher, dass `raw.githubusercontent.com` einer
Umbenennung des Repositories nicht folge. Das ist **falsch** — es folgt ihr;
nachgeprüft am alten Repo-Namen. Die Datei existierte damals schlicht noch
nicht im Repository, sie kam erst mit 1.0.4 dazu. Die Adressen bleiben auf dem
heutigen Namen, aber aus dem richtigen Grund.

## Was 1.0.4 behebt

**`cron.php` liegt jetzt unter `bin/` statt unter `webfrontend/html/`.**

Aufgerufen wird die Datei ausschließlich vom Minutencron über die
PHP-Kommandozeile — nie über HTTP. Im HTML-Verzeichnis war sie zusätzlich für
jeden im Heimnetz abrufbar, und ein Aufruf ist nicht folgenlos:
`ro_events_check()` kann eine **Ansage über den Musicserver** auslösen und das
Meldefenster für Loxone setzen. Eine fremde Anfrage hätte also die Wohnung
sprechen lassen können.

- `cron/cron.01min` ruft die Datei jetzt über `REPLACELBPBINDIR` auf.
- `robo_lib.php` bleibt im HTML-Verzeichnis, weil dort auch `robo.php` liegt —
  der Endpunkt für den Miniserver. `cron.php` findet die Bibliothek über
  `REPLACELBPHTMLDIR`, mit Rückfall auf den Pfad relativ zur eigenen Datei für
  den Lauf aus dem ausgepackten Archiv. Bleibt beides erfolglos, bricht das
  Skript mit einer Meldung ab, statt still nichts zu tun.
- `postupgrade.sh` entfernt eine aus 1.0.3 stehengebliebene `cron.php` aus dem
  HTML-Verzeichnis — sonst hinge der Zweck des Umzugs davon ab, dass das Update
  das alte Verzeichnis restlos ersetzt.

**Nur noch ein Cron-Durchgang zur Zeit** (`flock` mit `LOCK_NB`). Nicht die
Rechenzeit war das Problem, sondern die Meldung: Zwei überlappende Durchgänge
lesen `ev_N.json` beide am Anfang und schreiben es beide erst am Ende — beide
sähen denselben Übergang „reinigt → fertig" und beide sagten ihn an.

**`?ptest=1` ist tokenpflichtig geworden**, wie `?cmd=` es seit 1.0.2 ist. Der
Aufruf setzt `PTEST=1` für fünf Minuten, woraufhin das Loxone-Programm eine
echte Pushnachricht schickt. Ohne Token konnte jedes Gerät im Netz dem Anwender
Meldungen aufs Telefon schicken. Die Prüfung fängt die leere Sollseite **vor**
`hash_equals` ab: `hash_equals('', '')` liefert `true`, der Endpunkt wäre sonst
gerade dann offen gewesen, wenn noch gar kein Token vergeben ist.

**Der Plugin-Ordner wird ermittelt, nicht geraten.** Bis 1.0.3 fiel
`ro_paths()` auf den festen Namen `saugrobo` zurück, sobald
`config/plugins/<ordner>` noch fehlte — etwa im Augenblick der Installation.
Hängt LoxBerry bei einer Zweitinstallation einen Zähler an (`saugrobo_01`, weil
der Name schon belegt war), schrieb diese dann in die Konfiguration der ersten.
Der feste Name greift jetzt nur noch dort, wo der ermittelte nachweislich kein
Plugin-Ordner sein kann: aus dem ausgepackten Archiv heraus heißt er `html`
bzw. `htmlauth`.

**`PRERELEASECFG` zeigte ins Leere.** In 1.0.2 war der Eintrag leer, obwohl
Auto-Update eingeschaltet ist; 1.0.3 füllte ihn — aber mit dem **alten**
Repo-Namen (ohne `-Valetudo`). Der Abruf ergab `404: Not Found`. Grund war
allerdings nicht der alte Name: `prerelease.cfg` existierte im Repository
schlicht noch gar nicht, sie kam erst mit dieser Fassung dazu. GitHub leitet
nach einer Umbenennung weiter, `raw.githubusercontent.com` ebenso — das ist
nachgeprüft. Die Adressen stehen jetzt trotzdem auf dem heutigen Namen: Auf
ein Weiterleitungsziel sollte sich ein Auto-Update nicht stützen, es
verschwindet in dem Augenblick, in dem jemand den alten Namen neu vergibt.

**An den Loxone-Adressen ändert sich nichts** — außer beim Test-Push, der nun
`&token=` braucht. `robo.php` bleibt, wo es ist, mit denselben Parametern.

## Was 1.0.3 behebt

Drei Meldungen eines Mitlesers. Alle drei treffen zu — bei der Zeitgrenze
stimmen die genannten Zahlen sogar auf die Sekunde.

### Vier Abrufe hintereinander, jeder mit sechs Sekunden Geduld

`ro_state()` holt Zustand, laufende Statistik, Gesamtstatistik und
Verbrauchsmaterial nacheinander. Nachgemessen gegen ein Gegenstück, das die
Verbindung annimmt und dann schweigt — der schlimmste Fall, denn ein
abgeschaltetes Gerät weist die Verbindung sofort ab und kostet nichts:

| | vorher | nachher |
|---|---|---|
| ein einzelner `ro_get()` | 6,0 s | 2,0 s |
| `ro_state()` (vier Abrufe) | **24,0 s** | 2,0 s |
| `robo.php` — was Loxone sieht | **24,1 s** | 2,1 s |
| derselbe Aufruf gleich danach | 24,1 s | **0,0 s** |
| `ro_events_check()`, zwei Roboter | **48,1 s** | 4,0 s |

Die 48 Sekunden sind mehr als der Cron-Takt: Der nächste minütliche Lauf
startet, bevor der vorige fertig ist. Und die 24,1 Sekunden in `robo.php`
bekommt Loxone gar nicht zu sehen — der Miniserver bricht einen virtuellen
HTTP-Eingang nach wenigen Sekunden ab, während auf dem LoxBerry ein Arbeiter
blockiert bleibt.

Drei Änderungen statt einer:

1. Zeitgrenze **6 → 2 s**, wie vorgeschlagen. Valetudo antwortet im eigenen
   Netz in Millisekunden.
2. **Abbruch nach dem ersten gescheiterten Abruf**, ebenfalls wie
   vorgeschlagen — die drei folgenden werden gar nicht mehr versucht.
3. Ein **Merker „antwortet gerade nicht"** (60 s). Solange er steht, kehrt
   `ro_get()` sofort zurück. Das ist die letzte Zeile der Tabelle: Bei
   Loxone, das im Sekundentakt pollt, ist das der Unterschied zwischen
   „hängt" und „antwortet". Befehle (`ro_put`) dürfen weiterhin etwas länger
   warten, aber nicht mehr acht Sekunden — jetzt vier.

Gegengeprüft mit einem *antwortenden* Roboter: alle vier Abrufe werden nach
wie vor gemacht, Fläche, Dauer, Gesamtstatistik, Bürsten, Filter, Sensor und
die Materialwarnung kommen unverändert an.

### Nicht atomar geschriebene Zwischenspeicher — zutreffend

`file_put_contents` kürzt die Datei zuerst auf null; wer in diesem Augenblick
liest, bekommt eine leere oder halbe Datei. Der Zwischenspeicher, die
Merkdatei für die letzte Reinigung und das Kürzen des Protokolls laufen jetzt
über Nebendatei plus `rename()`.

### Protokoll: Speicher ja, `tail` nein

Der Hinweis auf den RAM stimmt. Der empfohlene Weg über das Programm `tail`
ist aber die **langsamere** Lösung — an einer 522-kB-Datei gemessen, 200
Zeilen Ausgabe:

| Verfahren | Zeit | Speicher |
|---|---|---|
| `file()` + `array_reverse` (bisher) | 0,8 ms | 1436 KB |
| `exec("tail -n 200")` (empfohlen) | 1,7 ms | 34 KB |
| rückwärts mit `fseek` (jetzt) | **0,3 ms** | **34 KB** |

Rückwärts lesen ist bei beidem besser und kommt ohne fremden Prozess aus.

### Hausstandard

Die Reiter waren `<div>` ohne Verweis, `sm-active` vergab allein das
JavaScript — ohne JavaScript war die Seite leer und die Reiter nicht einmal
anklickbar. Jetzt echte Verweise mit serverseitigem `sm-active`, alle vier
über `?form=…` geprüft. Dazu `uninstall` und `prerelease.cfg` ergänzt
(`PRERELEASECFG` war leer bei eingeschaltetem Auto-Update), vier tote
Sprachschlüssel entfernt — 236 Schlüssel, deutsch und englisch deckungsgleich
— und das Symbol auf das neue Hausmuster gebracht. Beide PHP-Fassungen
liefern in beiden Sprachen zeichengleiche Ausgabe ohne eine Meldung.

## Funktionen

- **Ein Endpunkt** fasst Zustand, Anbauteile, Ladestation, Stufen, Statistik
  (aktuell und gesamt), Verbrauchsmaterial und Valetudos Ereignisliste
  zusammen — ein virtueller Eingang alle 30 Sekunden genügt
- **Statuszahl** für Loxone: 0 in der Ladestation, 1 bereit, 2 reinigt,
  3 pausiert, 4 fährt zur Station, 5 fährt, 8 unbekannt, 9 Fehler
- Batterie, Ladezustand, Herstellerfehlercode mit **Schwere** und **betroffenem
  Teil**
- **Anbauteile**: Staubbehälter, Wassertank, Wischmodul — und der Zustand der
  Absaugstation (bereit, saugt ab, reinigt, trocknet, Fehler)
- **Stufen**: Saugstärke, Wischwassermenge und Betriebsart, lesbar *und*
  setzbar
- Letzte Reinigung (m²/Minuten) und Gesamtwerte (m², Stunden, Anzahl)
- **Verbrauchsmaterial** in Reststunden (Filter, Haupt- und Seitenbürsten,
  Sensoren, Räder, Wischbezug) und in Prozent für die Teile der Station
  (Filter, Bürste, Staubbeutel, Reinigungsmittel) — mit eigener Warnschwelle je
  Einheit → `MATWARN`, dazu Knöpfe zum Zurücksetzen nach dem Wechsel
- **Valetudo-Ereignisse**: Staubbehälter voll, Verbrauchsteil aufgebraucht,
  Wischmodul prüfen, Störung, Karte geändert
- **Steuerung** per GET: `start`, `stop`, `pause`, `home`, `locate`,
  `segments`, `zone`, `goto`, `fan`, `wasser`, `modus`, `absaugen`,
  `wischwaschen`, `wischtrocknen`, `reset`, `ruhezeit`, `evquittieren`
- **Meldungen**: Reinigung fertig (mit Fläche und Dauer), Störung, Wartung
  fällig, Valetudo-Ereignis — als Ansage (TTS) und/oder Push über Loxone
- **Lebenszeichen**: `ALTER` und `ZAEHLER`, über MQTT `status/ok`, `status/ts`,
  `status/zaehler`. `ALTER` über 180 s heißt: Meldungen, `ANN` und die
  MQTT-Werte kommen nicht mehr; `OK` und die übrigen Werte fragt der Endpunkt
  selbst beim Roboter ab
- **Antwortet der Roboter nicht**, steht `OK=0` und `CODE=8`; alle übrigen
  Werte bleiben auf dem letzten Messwert, am Endpunkt wie über MQTT. In Loxone
  gilt ein Wert deshalb nur zusammen mit `OK`
- **Gleiche Sollwerte** (`fan`, `wasser`, `modus`, `ruhezeit`) gehen
  innerhalb von 60 s nur einmal an Valetudo (`UNVERAENDERT=1`); Aufträge wie
  `start`, `stop`, `home` und Raumreinigungen wirken immer
- **Ansage** über Music Server, AudioServer4Home, eine eigene URL-Vorlage, das
  eigene Plugin **Alexa-NG** (ab Werk nicht gewählt,
  https://github.com/timanders22/LoxBerry-Plugin-Alexa-NG) oder
  **Google-Lautsprecher über Chromecast 4 Lox NG** (ab Werk nicht gewählt, siehe
  unten); gesprochen heißt: die Gegenstelle hat sie mit HTTP 2xx angenommen
- **Selbstprüfung** im Reiter Test, **Sicherung** der Einstellungen über zwei
  Knöpfe, **Anmeldung** an Valetudo (HTTP Basic Auth)
- Bis zu **2 Roboter**, MQTT, JSON, Protokoll mit Rotation
- Reiter: Einstellungen, MQTT, Einbindung in Loxone (mit drei kompletten
  Baustein-Listen aus dem Musterprojekt, je mit Bild und Anleitung, und zwei
  Vorlagen-Knöpfen), Test, Protokoll

## Endpunkte

Alle schaltenden Aufrufe brauchen `&token=`. Das aktuelle Token steht im Reiter
„Einbindung in Loxone“; ohne passendes Token antwortet der Endpunkt mit
HTTP 403.

| Aufruf | Zweck |
|---|---|
| `/plugins/saugrobo/robo.php` | Loxone-Zeile `ROBO;OK=..;CODE=..;BATT=..;…` |
| `/plugins/saugrobo/robo.php?dev=2` | derselbe Abruf für den zweiten Roboter |
| `/plugins/saugrobo/robo.php?json=1` | kompletter Zustand als JSON, inkl. Raumliste |
| `/plugins/saugrobo/robo.php?debug=1` | Klartext inkl. Fähigkeiten und Raumliste |
| `/plugins/saugrobo/robo.php?refresh=1&token=…` | Zwischenspeicher übergehen und wirklich messen (nur mit Token; ohne gilt der Zwischenspeicher) |
| `/plugins/saugrobo/robo.php?selftest=1&token=…` | prüft das Token, löst nichts aus |
| `/plugins/saugrobo/robo.php?ptest=1&token=…` | setzt `PTEST=1` für fünf Minuten |
| `/plugins/saugrobo/robo.php?cmd=start&token=…` | Reinigung starten (auch `stop`, `pause`, `home`, `locate`) |
| `/plugins/saugrobo/robo.php?cmd=segments&p=1,4&token=…` | nur bestimmte Räume; `1,4x2` = zwei Durchgänge |
| `/plugins/saugrobo/robo.php?cmd=zone&p=2000,2000,3000,3000&token=…` | Zone reinigen (Kartenkoordinaten) |
| `/plugins/saugrobo/robo.php?cmd=goto&p=2500,1800&token=…` | Position anfahren (Kartenkoordinaten) |
| `/plugins/saugrobo/robo.php?cmd=fan&p=max&token=…` | Saugstärke (`off, min, low, medium, high, max, turbo`) |
| `/plugins/saugrobo/robo.php?cmd=wasser&p=low&token=…` | Wischwassermenge |
| `/plugins/saugrobo/robo.php?cmd=modus&p=vacuum&token=…` | Betriebsart (`vacuum, mop, vacuum_and_mop, vacuum_then_mop`) |
| `/plugins/saugrobo/robo.php?cmd=absaugen&token=…` | Absaugstation von Hand auslösen |
| `/plugins/saugrobo/robo.php?cmd=wischwaschen&token=…` | Wischmodul in der Station waschen |
| `/plugins/saugrobo/robo.php?cmd=wischtrocknen&token=…` | Wischmodul in der Station trocknen |
| `/plugins/saugrobo/robo.php?cmd=reset&p=filter/main&token=…` | Verbrauchsteil zurücksetzen |
| `/plugins/saugrobo/robo.php?cmd=ruhezeit&p=22:00-07:00&token=…` | Nicht-stören-Zeit setzen; `p=aus` schaltet sie ab |
| `/plugins/saugrobo/robo.php?cmd=evquittieren&token=…` | offenes Valetudo-Ereignis wegdrücken |

Die Antwortzeile trägt 41 Felder. Die vollständige Liste mit Einheit, Grenzen
und Befehlserkennung steht im Reiter „Einbindung in Loxone“ — und lässt sich
dort mit einem Knopf als fertige Datei für Loxone Config erzeugen.

Die Bausteine der drei Baustein-Listen stehen fertig verbunden auf den Seiten „Saugroboter“,
„Saugroboter Wartung“ und „Saugroboter Steuerung“ im
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt), einer gemeinsamen
Projektdatei mit allen Plugin-Seiten und Vorlagen.

Derselbe Wert für `fan`, `wasser`, `modus` oder `ruhezeit` innerhalb von 60 s
geht nicht noch einmal an Valetudo: der Endpunkt antwortet
`CMD;OK=1;BEFEHL=…;UNVERAENDERT=1;SEIT_S=…`. Ein anderer Wert geht sofort
hinaus.

## MQTT

Optional, im eigenen Reiter. Veröffentlicht wird unter dem eingestellten
Themenpräfix (Vorgabe `saugrobo`), ein zweiter Roboter unter `saugrobo/2/…`.
Neben den 41 Feldern gehen vier Klartexte hinaus (`status`, `fehlertext`,
`ereignistext`, `meldung`) und das Lebenszeichen unter `saugrobo/status/`.

Sechs Werte gehen seit 1.1.10 unter **zwei Namen** hinaus, mit gleichem Wert
und gleicher Retain-Regel: `batt` = `batterie`, `bhaupt` = `buerste_haupt`,
`bseite` = `buerste_seite`, `dauerg` = `dauer_gesamt`, `flaecheg` =
`flaeche_gesamt`, `matwarn` = `material_warn`. Die Langform gilt für
bestehende Loxone-Vorlagen, die diese Namen abonniert haben; neue Eingänge
nehmen die Kurzform. Die Deinstallation leert beide.

Zurückbehalten (retained) gehen nur die Aussagen des Geräts: Zustand,
Fehlercode, Verbrauchsteile, Gesamtwerte, Anbauteile, Station, Stufen,
Ereignisse, dazu die Freigaben `audio`/`push` und `status`. Flüchtig gehen
`ok` (Ergebnis der eigenen Abfrage), `batt`, die Zeitfenster `ann`/`ptest`,
die Texte `fehlertext`, `ereignistext`, `meldung` und das Lebenszeichen. Ist
der Roboter nicht erreichbar, gehen nur `ok 0`, `code 8` (flüchtig), die
Werte, die das Plugin selbst bildet (`ann`, `audio`, `push`, `ptest`,
`meldung`), und das Lebenszeichen hinaus; die Gerätewerte bleiben im Broker
auf dem letzten gemessenen Stand. Ist nur eine Teilabfrage nicht lesbar, geht
ihre Gruppe nicht hinaus. Die Themenliste im
Reiter MQTT nennt je Thema, ob es retained ist.

Gesendet werden nur geänderte Werte, alle 30 Minuten der volle Satz; `ok` und
das Lebenszeichen gehen in jedem Lauf hinaus, mit 5 ms Abstand zwischen zwei
Datagrammen. Nach jedem Speichern der Einstellungen geht der volle Satz hinaus.
Nach einem Präfixwechsel, dem Ausschalten von MQTT oder dem Austragen eines
Roboters räumt der Minutenlauf die zurückbehaltenen Themen unter dem
bisherigen Präfix im Broker ab und liest dort nach. Die Deinstallation leert
die zurückbehaltenen Themen — auch die noch vorgemerkten — und liest beim
Broker nach.

**Unter MQTT-Gateway V1 braucht der Miniserver das Abo** `<präfix>/#`. Das
Plugin trägt es selbst in `config/plugins/saugrobo/mqtt_subscriptions.cfg`
ein und führt es nach einem Präfixwechsel nach; das Gateway liest diese
Datei. Fehlt dort etwas, hilft der Eintrag von Hand (System → MQTT Gateway →
Subscriptions). Unter V2 erscheint die Themengruppe von selbst. Das Plugin
misst `Mqtt.Gatewayversion` und zeigt nur den Satz, der zur installierten
Fassung passt.

## Ansage über Google-Lautsprecher (Chromecast 4 Lox NG)

Als Ausgabeweg der Sprachausgabe lässt sich **„Google-Lautsprecher (Chromecast 4
Lox NG)“** wählen; ab Werk ist sie nicht gewählt. Gesprochen wird über das Plugin
Chromecast 4 Lox NG auf demselben LoxBerry, ab der Fassung mit der Sprachausgabe
für andere Plugins (1.3.15).

* **Einrichten im Chromecast-Plugin:** Reiter *Einstellungen*, Abschnitt
  *Sprachausgabe für andere Plugins*: den Haken einschalten (ab Werk aus), ein
  Sprechtoken festlegen und wahlweise ein Standardgerät.
* **Hier eintragen:** Lautsprecher (leer = Standardgerät; ein Name aus der
  Geräteliste, auch das MQTT-Thema, mehrere mit Komma, `gruppe:Name` oder
  `alle`), Lautstärke (leer = Ansagelautstärke des Chromecast-Plugins) und das
  Sprechtoken. Es ist ein anderes als das von Alexa-NG und wird wie ein
  Kennwort behandelt: nie in der Seite, nie in der Sicherung.
* **Aufruf:** `POST http://127.0.0.1:<Webport>/plugins/chromecast-4lox-ng/index.php`,
  das Token nur im Körper. Als gesendet gilt nur `HTTP 200` mit
  `SPRECHEN;OK=1` – der Dienst hat die Ansage bei den verbundenen Lautsprechern
  eingereiht. Derselbe Text binnen 30 s gilt als gesendet (`UNVERAENDERT`),
  wird aber nicht wiederholt.
* **Bei Ausfall** (Plugin fehlt oder ist älter als 1.3.15, Dienst aus,
  Lautsprecher nicht verbunden, Token falsch, Stundengrenze) entfällt die
  Ansage. Es wird nicht still auf einen anderen Lautsprecher gewechselt und
  nicht selbst wiederholt; Protokoll und Reiter Test nennen HTTP-Code und
  Grund. Im Protokoll steht von der Ansage nur ihre Länge.
* **Reiter Test:** Die Zeile „Antwortet Chromecast 4 Lox NG, passt das
  Sprechtoken?“ fragt nur bei offenem Reiter (Selbsttest, es wird nichts
  gesprochen); der Knopf „Testansage sprechen“ zeigt die Antwort.

## Voraussetzung

Entweder läuft auf dem Roboter **Valetudo** (Fassung mit `/api/v2`) – dann werden
keine Cloud-Dienste benötigt, die Kommunikation bleibt im eigenen Netz. Hat Valetudo
eine Anmeldung eingeschaltet (Settings → Connectivity → HTTP Basic Auth),
gehören Benutzer und Kennwort in den Reiter Einstellungen.

Oder es ist ein **Xiaomi-Saugroboter** mit der Mi-Home-App (Gerätetyp „Xiaomi“, gemessen
mit dem T12 `xiaomi.vacuum.b106bk`): Auch er wird im Heimnetz angesprochen (miIO, UDP 54321,
verschlüsselt mit seinem Token). Nur das Holen des Tokens meldet sich einmal bei Xiaomi an.

## Datenschutz

Es sind **keine persönlichen Daten** im Plugin enthalten. Adressen und
Einstellungen liegen ausschließlich lokal
(`config/plugins/saugrobo/robo.json`, Rechte `600`).

Diese Datei trägt allerdings **das Aktionstoken** und — falls eingerichtet —
die Anmeldung an Valetudo. Dasselbe gilt für die Sicherungsdatei, die der Knopf
im Reiter Einstellungen erzeugt: ohne das Token stünden nach dem Zurückspielen
alle Felder richtig, und das Plugin käme trotzdem nicht an die Anlage. Beide
Dateien gehören behandelt wie ein Passwort — nicht in ein Forum hängen und
nicht an einen Fehlerbericht heften. Die Sprechtoken für Alexa-NG und für
Chromecast 4 Lox NG stehen nie in der Sicherung.

Eine **Neuinstallation** spielt keine Einstellungen einer früheren Installation
ein: eine liegengebliebene Zweitschrift (`config/plugins/saugrobo.backup.json`)
wird als `.alt` beiseitegelegt, und die Deinstallation räumt sie ab. Nur eine
Aktualisierung übernimmt die Einstellungen.

## Lizenz

MIT — siehe [LICENSE](LICENSE).
