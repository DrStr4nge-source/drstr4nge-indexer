# Changelog

Alle wichtigen Änderungen am DrStr4nge Indexer. Die Versionen bis 1.8 wurden rückblickend aus der Entwicklung zusammengefasst.

## [1.43.0] – 2027-01-02

Sicherheits-Update nach einer Prüfung des ganzen Programms. **Bitte zeitnah einspielen.**

- **Eingeschleuster Code über die E-Mail-Adresse.** Wer sich mit einer präparierten Adresse registrierte, konnte im Browser des Admins Code ausführen, sobald dieser das Konto löschen wollte. Solche Adressen werden abgelehnt, und die Benutzerliste gibt sie sicher aus. Bei Adressen mit Apostroph (o'brien@…) fehlte dadurch auch die Rückfrage vor dem Löschen, sie kommt jetzt immer.
- **Veraltete Pakete.** `update.sh` aktualisiert jetzt Laravel und alle Pakete innerhalb ihrer Hauptversion. Darin sind bekannte Lücken geschlossen, unter anderem beim Prüfen von Mail-Adressen. Klappt es nicht, kommen die alten Pakete zurück. Abschalten: `SKIP_PACKAGES=1`.
- **Neues Passwort beendet alle anderen Sitzungen.** Bisher blieb ein Angreifer angemeldet.
- **Neue E-Mail-Adresse nur mit aktuellem Passwort.**
- **Zwei-Faktor-Anmeldung:** Passwort, Profil und API-Key eines Admins lassen sich erst nach dem Code ändern. Nach 20 falschen Codes ist bis zu einen Tag Schluss (`php artisan indexer:2fa-entsperren` hebt das auf).
- **"Passwort vergessen"** verrät nicht mehr, ob es ein Konto gibt, und ist wie Anmeldung, Passwortwechsel und VIP-Kauf gegen Dauerfeuer gebremst.
- **Sicherungen vor dem Update** (`/var/backups/drstr4nge`) und die `.env` kann nicht mehr jeder Benutzer des Servers lesen. Das Datenbank-Passwort steht nicht mehr in der Prozessliste.
- Endlose Suchanfragen und riesige NZBs (über 400.000 Artikel) legen den Server nicht mehr lahm.
- Der TMDB-Schlüssel landet nicht mehr im Log. Zusätzliche Schutz-Angaben für den Browser.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.42.2] – 2027-01-02

- **Sicherheit: Link in der Mail "Passwort vergessen" ließ sich umbiegen.** Der Link wurde aus dem Domainnamen der Anfrage gebaut, und den bestimmt der Absender. Ein Angreifer konnte so für ein fremdes Konto eine Mail auslösen, deren Link auf seine eigene Seite zeigt, und nach einem Klick des Opfers das Passwort neu setzen. Links in Mails kommen jetzt immer aus `APP_URL`. Dasselbe gilt für die Mails zu Uploader-Bewerbungen. **Bitte zeitnah einspielen.**
- **Neu, freiwillig:** `INDEXER_HOSTS=deine-domain.de` in der `.env` weist Anfragen mit fremdem Domainnamen ganz ab. Neue Installationen mit Domain setzen das von selbst. Aufrufe über eine Heimnetz-IP gehen weiter.

Keine Datenbank-Wanderung. `APP_URL` muss deine öffentliche Adresse enthalten, `update.sh` zeigt sie an.

## [1.42.1] – 2026-12-30

- **Hochgeladene NZBs stehen sofort ganz oben.** Bisher wurden sie nach dem alten Usenet-Datum einsortiert: Ein Film vom November fehlte bei "Gerade reingekommen", und Radarr und Sonarr sahen ihn nicht als neu. Jetzt zählt der Zeitpunkt des Hochladens, das echte Datum steht weiter in der NZB. Schon hochgeladene Releases rückt das Update nach oben.
- Startseite und Zähler werden nach einem Upload sofort aufgefrischt, Cover und Filminfos gleich danach geholt statt erst mit dem nächsten Zeitplan.
- Außer der Blacklist blendet nichts mehr still aus: Die Mindestgröße gilt für hochgeladene NZBs nicht. Unvollständige NZBs und solche ohne lesbaren Namen werden mit Grund abgelehnt.

Eine kleine Datenbank-Wanderung (eine Spalte in `releases`). Kein neuer .env-Eintrag.

## [1.42.0] – 2026-12-30

- **Gesammelte NZBs als ZIP oder RAR.** Uploader und Admins können ein Archiv mit vielen NZB-Dateien auf einmal hochladen, der Import-Ordner und `indexer:import-nzb` nehmen Archive ebenfalls. Jede NZB darin wird einzeln geprüft (Blacklist, Doppelte) und einzeln angerechnet.
- Große Archive halten die Webseite nicht auf: Nach 45 Sekunden übernimmt der Zeitplan den Rest.
- Grenzen: höchstens 2.000 NZBs und 1 GB ausgepackt je Archiv. Archive mit Passwort und geteilte RARs werden abgelehnt.
- Für RAR installiert `update.sh` das Paket `libarchive-tools`.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.41.1] – 2026-12-30

- **"Test-Mail schicken" meldete immer Erfolg.** Auch wenn der Mailversand abgeschaltet war (`MAIL_MAILER=log`) oder der Mailserver ablehnte. Jetzt steht dort, ob die Mail angenommen wurde, und sonst der Grund.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.41.0] – 2026-12-30

- **Als Uploader bewerben.** Mitglieder finden "Uploader werden" im Menü oben rechts und auf der VIP-Seite. Admins bekommen eine Mail und entscheiden unter Admin > Bewerbungen, auf Wunsch mit einer Nachricht. Das Mitglied sieht den Stand auf der Seite und bekommt eine Mail.
- Nach einer Ablehnung ist 30 Tage Pause. Bewerbungen lassen sich unter Admin > Einstellungen abschalten.

Eine Datenbank-Wanderung (Tabelle `uploader_applications`). Kein neuer .env-Eintrag.

## [1.40.0] – 2026-12-30

- **Uploader.** Unter Admin > User lassen sich Mitglieder zum Uploader machen. Sie haben VIP, solange sie Uploader sind, und eine eigene Seite "Hochladen" für NZB-Dateien. Uploads sind sofort sichtbar.
- **Zurückstufung.** Wer 6 Monate (Admin > Einstellungen, 0 = nie) kein neues Release hochlädt, wird wieder normales Mitglied. 14 Tage vorher kommt ein Hinweis per Mail und auf der Startseite. Es zählen nur neue, vollständige Releases. Gekauftes VIP bleibt unberührt.
- Admin > User zeigt je Uploader Anzahl, letzten Upload und Frist, mit Filter "Nur Uploader".
- **Blacklist beim NZB-Import.** Gesperrte NZB-Dateien werden jetzt gar nicht erst angelegt, sondern abgelehnt, beim Upload, im Admin und im Import-Ordner.

Eine Datenbank-Wanderung (Tabelle `uploads`, zwei Spalten in `users`). Kein neuer .env-Eintrag.

## [1.39.1] – 2026-12-30

- **Die Zahl der Releases war viel zu hoch.** Startseite und Admin zählten jede Zeile der Tabelle, also auch angefangene Uploads, Verschleiertes und Spam, auf der Startseite sogar nur geschätzt. Jetzt zählt überall nur, was in der Suche erscheint: vollständig, mit Namen, kein Spam. Das gilt auch für "Heute neu", "Zuletzt gefunden" und die Zahl je Newsgroup.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.39.0] – 2026-12-30

- **NZB-Import.** Manche Posts zeigen in der Gruppe nur Zufallstext, jeder Artikel mit anderem Absender. Daraus kann kein Indexer ein Release bauen, das kann nur die NZB des Uploaders. Solche NZB-Dateien lassen sich jetzt einlesen: Admin > NZB-Import (Upload), der Ordner `storage/app/nzb-import` (alle 5 Minuten) oder `php artisan indexer:import-nzb PFAD`.
- Der Dateiname wird zum Namen des Releases, danach gelten die üblichen Regeln (Kategorie, Blacklist, Mindestgröße, PreDB, Cover).
- Steht ein Passwort in der NZB, bleibt es erhalten und wird beim Download mitgeliefert. Solche Releases gelten nicht als "passwortgeschützt" und werden nicht gelöscht.
- Doppelte werden erkannt: gleiche Artikel, oder gleicher Name bei gleicher Größe.

Eine kleine Datenbank-Wanderung (eine Spalte in `releases`). Kein neuer .env-Eintrag nötig.

## [1.38.0] – 2026-12-30

- **Newsgroup entfernen, Releases behalten.** Unter Admin > Newsgroups heißt der Knopf jetzt "Entfernen": Die Gruppe wird nicht mehr gelesen und verschwindet aus der Liste, ihre Releases bleiben in der Suche und lassen sich weiter laden. Bisher wurden sie mitgelöscht.
- Neuer Abschnitt "Entfernte Gruppen": wieder aufnehmen, oder die Releases endgültig löschen (nur noch dort, mit Rückfrage). Wer eine entfernte Gruppe oben neu einträgt, nimmt sie ebenfalls wieder auf.
- Ein gerade laufender Crawl der Gruppe hört beim nächsten Block auf.

Eine kleine Datenbank-Wanderung (eine Spalte in `newsgroups`). Kein neuer .env-Eintrag.

## [1.37.5] – 2026-12-29

- **Nach einem Neustart oder Absturz der Datenbank stand der Crawler bis zu zwei Stunden.** Endet eine Aufgabe, während die Datenbank weg ist, kann sie ihre Sperre im Zeitplan nicht lösen. 1.37.2 erkannte nur einen Neustart des ganzen Servers. Jetzt löst der Zeitplan die alten Sperren auch, wenn nur die Datenbank neu gestartet wurde.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.37.4] – 2026-12-29

Anlass: Der Arbeitsspeicher lief voll, und Linux beendete mehrmals am Tag die Datenbank.

- **Riesige Gemische aus verschleierten Uploads.** Verschleierte Posts werden über Absender, Dateianzahl und Stunde zusammengefasst. Postet jemand ohne Pause, wuchs daraus ein "Release" von mehreren Hundert GB. Seine Artikel-Liste musste bei jedem Block komplett in den Speicher, in mehreren Prozessen zugleich. Ab 100 GB (`INDEXER_MAX_OBFUSCATED_GB`, 0 = keine Grenze) kommt nichts mehr dazu, und solche Einträge werden auch nicht mehr geprüft.
- **`indexer:pre-deobfuscate` lud bis zu 500 Releases mit Artikel-Liste auf einmal.** Jetzt eines nach dem anderen. 1.37.3 hatte das verschärft, weil seitdem nur noch die großen Releases ausgewählt wurden.
- `indexer:metadata` und `indexer:pre-fetch` laden keine Artikel-Listen mehr, `indexer:recategorize` arbeitet in kleineren Blöcken.
- `indexer:recategorize` leerte die Artikel-Liste noch bei "zu klein". Wie im Crawler gilt das jetzt nur für Blacklist-Treffer.
- War die Datenbank kurz weg, merkte sich ein laufender Prozess alle Admin-Einstellungen als "aus" und speicherte zum Beispiel verschleierte Releases, obwohl das abgeschaltet war.

Keine Datenbank-Wanderung. Der neue Wert gilt auch ohne .env-Eintrag.

## [1.37.3] – 2026-12-28

Anlass: In einer Gruppe fehlen Releases, obwohl der Crawler auf dem neuesten Stand ist und "Verschleierte: an" steht.

- **Uploads in kleinen Häppchen erschienen nie.** Jeder Upload ist am Anfang kleiner als die Mindestgröße (120 MB bei Filmen und Serien) und galt damit kurz als Spam. Dabei wurde seine Artikel-Liste geleert. Die Teile fehlten für immer, und kam der Rest ebenfalls in kleinen Blöcken, begann das Release jedes Mal von vorn. Geleert wird jetzt nur noch bei Blacklist-Treffern.
- **Die Namensprüfung wurde überrannt.** `indexer:inspect` (300 Releases alle fünf Minuten) und `indexer:pre-deobfuscate` nahmen einfach die neuesten Einträge. Eine Gruppe voller verschleierter Einzeldateien belegte damit alle Plätze. Jetzt geht es reihum durch alle Gruppen, und verschleierte Einträge unter 50 MB (`INDEXER_DELETE_OBFUSCATED_SMALL_MB`) sowie Spam werden übersprungen.
- **Neu: `php artisan indexer:probe alt.binaries.xyz`** liest eine Stichprobe der Gruppe und zeigt, wie die Artikel gepostet sind und was der Indexer daraus macht. Ändert nichts.

Schon verlorene Teile kommen nur über "Neu einlesen" zurück. Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.37.2] – 2026-12-28

- **Nach einem Neustart des Servers stand der Crawler bis zu zwei Stunden.** Der Zeitplan merkt sich im Zwischenspeicher, dass eine Aufgabe läuft. Wurde der Server währenddessen neu gestartet, blieb dieser Eintrag stehen: Der Crawl wartete bis zu zwei Stunden, das Aufräumen bis zu zwei Tage. `php artisan schedule:run` meldete dabei nur "No scheduled commands are ready to run". Jetzt erkennt der Zeitplan einen Neustart an der Startkennung des Systems und löst die alten Sperren beim ersten Aufruf von selbst.
- Sofort-Hilfe auf älteren Versionen: `php artisan schedule:clear-cache`.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.37.1] – 2026-12-22

Anlass: In `alt.binaries.hou` stehen bei anderen Indexern Dutzende neue Releases, hier nicht. Der Crawler ist es nicht – die Gruppe ist bis zum letzten Artikel gelesen. Die Releases werden absichtlich übersprungen: Sie sind verschleiert gepostet, und die Einstellung "Verschleierte Releases nicht speichern" ist an. Andere Indexer speichern sie und holen den echten Namen danach aus PAR2 oder der PreDB.

- **Neu: Ausnahme je Gruppe.** Unter Admin > Newsgroups hat jede Gruppe den Knopf "Verschleierte: aus/an". Steht er auf "an", speichert der Crawler in dieser Gruppe auch verschleierte Releases, obwohl die allgemeine Einstellung sie überspringt. Die vorhandene Kette läuft dann von selbst: `indexer:inspect` liest den Namen aus der PAR2-Datei, `indexer:pre-deobfuscate` gleicht mit der PreDB ab, und was danach keinen Namen hat, löscht das Aufräumen wieder (unter 50 MB nach 6 Stunden, sonst nach 3 Tagen).
- So bleibt die Datenbank klein: Die grossen Gruppen voller Datenmüll bleiben übersprungen, nur die Gruppen, auf die es ankommt, werden ausgenommen.
- Bestehendes Verhalten ändert sich nicht, solange kein Knopf gedrückt wird.

Eine kleine Datenbank-Wanderung (eine Spalte in `newsgroups`, wenige Zeilen, läuft sofort durch). Kein neuer .env-Eintrag.

## [1.37.0] – 2026-12-20

Zwei Dinge: Der Crawler ist umgebaut, damit neue Releases schneller im Index stehen. Und es gibt jetzt eine echte Testumgebung – alle 213 Tests laufen vor jeder Auslieferung wirklich durch, statt nur auf dem Papier.

**Crawler in zwei Bahnen**

Bisher bekam jede Gruppe einen Prozess, der erst das Neueste las und danach bis zu `INDEXER_CRAWL_MINUTES` lang Rückstand. Das hatte zwei Folgen:

- Gab es nicht mehr Verbindungen als Gruppen (Standard: 4 Verbindungen), startete kein einziger Helfer, und die letzten Gruppen warteten minutenlang auf eine freie Verbindung.
- Das Neueste einer Gruppe kam nur einmal je Lauf dran, also alle acht bis neun Minuten.

Jetzt gibt es zwei getrennte Bahnen:

- **Neuestes:** Ein Viertel der Verbindungen (mindestens eine) liest reihum das Neueste jeder Gruppe – und zwar während des ganzen Laufs immer wieder, alle 60 Sekunden (`INDEXER_CRAWL_HEAD_SECONDS`). Keine Gruppe wartet mehr hinter dem Rückstand einer anderen.
- **Rückstand:** Alle übrigen Verbindungen holen nach, verteilt auf die Gruppen mit dem meisten offenen Rest. Auch mit vier Verbindungen und fünf Gruppen sind das drei Prozesse statt null.
- `php artisan indexer:status` zeigt die Aufteilung ("4 Verbindungen für 5 aktive Gruppen: 1 fürs Neueste, bis zu 3 für den Rückstand") und die laufenden Rückstand-Prozesse je Gruppe. Die fehlten in der Anzeige bisher ganz.
- Unter acht Verbindungen kommt dort ein Hinweis: Das Einlesen selbst ist nicht der Engpass (gemessen: rund 50.000 Artikel je Sekunde und Prozess), sondern das Herunterladen der Kopfzeilen. Mehr Verbindungen bedeuten direkt mehr Tempo.

Geprüft mit einem nachgebauten Usenet-Server, fünf Gruppen mit laufend neuen Artikeln, MariaDB wie auf dem Server: Die Zahl der Verbindungen wird nie überschritten (4 und 12 getestet), kein Artikel wird doppelt oder gar nicht gelesen.

**Behobene Fehler**

- **Geistertreffer in der Suche.** `ReleaseIndex::sync()` hielt ein Release für "neu", solange dieselbe Instanz lebte (`wasRecentlyCreated` bleibt bis zum Prozessende wahr). Folge im Crawler: Jeder Nachtrag zu einem frisch angelegten Release ging noch einmal an Manticore, und ein Release, das in derselben Runde Spam wurde, blieb im Suchindex stehen. Auch die "Index-Bewegung" zählte solche Abgänge nicht.
- Registrierung mit Einladungslink: Nach einem Fehlversuch stand im Feld der alte, falsche Code statt des Codes aus dem Link.
- `ReleaseBuilder` fragte bei jedem neuen Release zweimal nach, ob es schon existiert.

**Tests**

- Sechs Tests waren veraltet (Mindestgröße 120 MB, "Spam nicht speichern", neue Release-Tabelle) und sind angepasst. Vier weitere haben den Geistertreffer-Fehler oben aufgedeckt.
- Neu: Tests für die beiden Bahnen (jeder Artikel genau einmal), für die Aufteilung der Verbindungen und für das Nachreichen von Aufgaben.
- **Die Tests brechen auf dem laufenden Server jetzt sofort ab.** Dort ist die Konfiguration zwischengespeichert, die Vorgaben aus `phpunit.xml` gelten dann nicht: Die Tests liefen gegen die echte Datenbank und blieben an den Sperren des Crawlers hängen (so am 09.12.). Passiert ist dabei nichts – jeder Test läuft in einer Transaktion, die zurückgerollt wird –, aber dorthin gehören sie nicht.

Neuer .env-Eintrag: `INDEXER_CRAWL_HEAD_SECONDS=60` (kommt beim Update von selbst dazu). Keine Datenbank-Wanderung.

## [1.36.2] – 2026-12-13

Ein Ausfall von predb.me am 11.12. hat eine Schwäche sichtbar gemacht: `indexer:pre-fetch` lief alle fünf Minuten in die Zeitüberschreitung und meldete sich als Fehlschlag. Der Laravel-Zeitplan macht daraus eine Ausnahme samt Stapelabzug – und der sagt nichts über die Ursache, die steht eine Zeile darüber.

- `indexer:pre-fetch` gibt keinen Fehler mehr zurück, wenn nur eine fremde Seite klemmt. Pre-Daten holen ist Beiwerk; dass predb.me oder predb.net gerade nicht antwortet, ist kein Fehlschlag des Befehls. Sichtbar bleibt es als Warnung im Log und im Admin unter "Pre zuletzt geholt".
- Antwortet ein RSS-Feed dreimal nicht, wird er eine halbe Stunde übersprungen. Vorher wartete der Befehl alle fünf Minuten bis zu einer Minute auf eine tote Seite (20 s Zeitlimit, zwei Wiederholungen) und schrieb jedes Mal dieselbe Zeile ins Log.
- "Pre zuletzt geholt" wird nur noch fortgeschrieben, wenn wirklich ein Feed geantwortet hat. Vorher stand im Admin "gerade geholt", obwohl nichts angekommen war.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.36.1] – 2026-12-09

Nachtrag zu 1.36.0: der Befehl, der die alten kaputten Namen in der Datenbank reparieren kann.

- **Neu: `php artisan indexer:repair-names`.** Setzt die vor 1.36.0 am Bindestrich zerlegten Namen wieder zusammen (`Show.S01E01.720p.WEB - DL.x264 - TEAM` wird `Show.S01E01.720p.WEB-DL.x264-TEAM`). Die Betreffzeile wird nicht gespeichert, der Schaden ist aber umkehrbar: `" - "` wird wieder `-`.
  - Angefasst wird nur, was danach wie ein Szenename aussieht: keine Leerzeichen mehr übrig, Punkte drin, mindestens zehn Zeichen. Ein Name wie `Artist - Album` oder `Die Sendung - Folge 3 - 1080p` bleibt unberührt.
  - `--nur-mit-pre` verlangt zusätzlich, dass der reparierte Name wirklich in der PreDB steht. Das ist der sicherste Weg, findet aber nur, was die PreDB kennt.
  - `--dry-run` ändert nichts und zeigt nur, was passieren würde (mit Beispielen).
  - Der Schlüssel (`guid`) wird mitgezogen, wo er sich aus dem Namen ergibt – sonst hätte der Crawler beim nächsten Teil desselben Releases ein zweites Release angelegt. Ob das der Fall ist, wird nachgerechnet: nur wenn sich der gespeicherte Schlüssel aus dem alten Namen ergibt, wird er neu gebildet. Verschleierte und Blind-Posts bleiben unangetastet.
  - Gibt es das richtig benannte Release schon (nach dem Update angelegt), wird das alte übersprungen und gezählt, nicht gelöscht.
  - Kategorie wird neu bestimmt, `pre_id` neu gesucht, Manticore fortgeschrieben, Cover und Filminfos neu angefordert. Vom Admin festgehaltene Releases (`locked`) bleiben aus.
  - Abbruch (Strg+C, Update, Neustart) ist gefahrlos: der Stand wird gemerkt, der nächste Lauf macht dort weiter. `--von-vorne` setzt zurück.
- `str_getcsv()` im PreDB-Einlesen bekommt Trennzeichen und Maskierung ausdrücklich mit: PHP 8.5 verwarnte, weil sich die Vorgabe ändert.
- `CoverImage::toWebp()` prüft erst die Kopfdaten des Bildes. `@imagecreatefromstring()` verwarnte bei Müll trotzdem, weil `@` einen eigenen Fehlerbehandler (Laravel, PHPUnit) nicht aufhält.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.36.0] – 2026-12-09

Ergebnis einer Fehlersuche über den ganzen Code. Der wichtigste Fund erklärt, warum von 226.502 Releases nur 86 einen Pre-Titel bekamen – und es sind zwei Ursachen, die sich gegenseitig verdeckt haben.

**Release-Namen wurden zerlegt (Hauptfund)**

- `SubjectParser::cleanPrefix()` hat an jedem Bindestrich geteilt und mit `" - "` wieder zusammengesetzt. Aus `Show.S01E01.720p.WEB-DL.x264-TEAM` wurde `Show.S01E01.720p.WEB - DL.x264 - TEAM`. Mit so einem Namen findet der PreDB-Abgleich nichts (Szenenamen haben keine Leerzeichen), die Suche findet weniger, und die Kategorie-Erkennung greift ins Leere. Jetzt wird nur noch an Trennern **mit** Leerzeichen geteilt; ein Bindestrich ohne Leerzeichen gehört zum Namen.
- Trenner am Zeilenrand werden vorher abgeschnitten, sonst blieb aus `(7/8) - Description - "…"` ein `Description` übrig.

**PAR2-Dateien wurden doppelt gezählt**

- Die PAR2-Festlegung schreibt jedes FileDesc-Paket mehrfach in die Datei, damit es aus jedem Teil wiederherstellbar ist. `Par2::fileNames()` hat jede Wiederholung als eigene Datei gezählt: doppelte `real_files`, doppelte `real_size`. Der Pre-Abgleich arbeitet mit 0,5 % Toleranz – bei doppelten Werten liegt er immer daneben. Entdoppelt wird jetzt über Datei-Kennung **und** Name.
- `PreMatcher::tolerance()` war verdreht: bei genauen PAR2-Werten war die Toleranz unter 1,2 GB **grösser** als bei geschätzten (6 MB Untergrenze gegen 3 %). Die Untergrenze gilt jetzt nur bis zur groben Toleranz.

**Rückstand wurde stillschweigend weggeworfen**

- Mit `INDEXER_BACKFILL_ROLLING=true` und `backfill_days = 0` (Standard) nahm `CrawlGroups` als Untergrenze "die neuesten 100.000 Artikel" – eine Anzahl, gemessen am ständig wachsenden Ende der Gruppe. Nach einem Tag Zuwachs war der gemerkte Rückstand aus `backfill_ranges` gelöscht und wurde nie gelesen (im Test: 4 Millionen Artikel). Das rollende Fenster greift jetzt nur, wenn auch Tage eingestellt sind.

**Prüfung auf Passwort: Falschpositive**

- `RarInspector` hat bei Müll hinter der RAR-Signatur (angefangener Artikel, falsches Segment) in 0,17 % (RAR4) bzw. 0,72 % (RAR5) der Fälle "verschlüsselt" gemeldet. Das setzt `status='passworded'`, und das Aufräumen löscht solche Releases nach einem Tag. Jetzt werden Kopfgrössen auf Plausibilität geprüft, bevor das Verschlüsselungs-Bit geglaubt wird: RAR4 0 %, RAR5 0,28 %.
- Dieselbe Stelle hat bei kaputten Daten mit negativen Positionen gelesen (`Uninitialized string offset -2902384706693082215` im Log). Behoben.

**Zähler und Index**

- Die "Index-Bewegung" aus 1.35.1 schrieb pro Release in die `cache`-Tabelle – mitten in der Speicher-Transaktion, also unter Zeilensperre. Bei über einer Million Bewegungen am Tag trafen sich dort alle Crawler-Prozesse. Gezählt wird jetzt im Arbeitsspeicher des Prozesses und einmal am Ende geschrieben.
- Manticore: `SHOW META` lief unter Umständen auf einer neu aufgebauten Verbindung und meldete dann 0 – die Seite zeigte Zeilen und daneben "0 Treffer". Eine 0 wird jetzt verworfen.
- Manticore: Eine Suchanfrage mit kaputten UTF-8-Bytes liess `preg_split` `false` liefern und warf einen TypeError. Ungültige Bytes werden jetzt verworfen.

**Einordnung und Schilder**

- `xXx` (die Filme mit Vin Diesel) landete in der Erwachsenen-Kategorie. Genau diese Schreibweise ist jetzt ausgenommen.
- Boxen und Tennis brauchen ein zweites Sport-Wort, damit `F1.Der.Film` ein Film bleibt. In der Liste fehlten `Fight Night`, `Undercard`, `Prelims`, `Main Event` und `Titelkampf`.
- Die Anime-Erkennung hatte eine dritte, veraltete Kopie der Video-Merkmale (ohne 576p, AVC, XviD, `WEB - DL`). Sie nutzt jetzt dieselbe Konstante wie der Rest.
- `Categorizer::VERSION` auf 7: `indexer:recategorize --if-changed` ordnet betroffene Releases von selbst neu ein.
- Schilder: `WEB-DL` wurde zu `WEB` + `DL`, und `DL` ist das Sprach-Schild (Dual Language) – englische Releases trugen damit "DL". Ebenso `DTS-HD`. Beide werden jetzt vor dem Trennen zusammengehalten.
- `TitleParser`: Tagesdatum mit Bindestrichen (`2024-03-17`) wurde als Film gelesen, Anime mit laufender Folgennummer (`E1100`) gar nicht. Beides erkannt; `Staffel 1`/`Season 1` liefert jetzt auch die Staffelnummer.

**PreDB-Einlesen**

- CSV-Dateien mit BOM (jedes Tabellenprogramm schreibt den) ergaben 0 Zeilen, weil die erste Spalte dann nicht `title` hiess.
- SQL-Dumps mit `CREATE TABLE` in einer Zeile (Adminer, phpMyAdmin) und Dumps ganz ohne `CREATE TABLE` (`mysqldump --no-create-info`) ergaben 0 Zeilen. Die Spalten werden jetzt auch aus der Zeile selbst bzw. aus der `INSERT`-Zeile gelesen.
- IRC: Ein `PING` mit vorangestelltem Servernamen (`:irc.server PING :abc`) wurde nicht beantwortet – der Server trennte nach dem Zeitlimit. Steuerzeichen (`\x01`, `\x07`) blieben in Titeln stehen und machten sie unzuordenbar. Beides behoben.

**Sicherheit**

- `Totp::verify()` hat einen leeren 2FA-Schlüssel akzeptiert: `unbase32('')` ergibt einen leeren HMAC-Schlüssel, und damit liess sich ein berechenbarer Code gegen ein Konto ohne eingerichtetes 2FA durchbringen. Leerer Schlüssel gilt jetzt nie.
- NOWPayments-IPN: Die Signatur wird zuerst gegen den unveränderten Rumpf geprüft; die Ersatzwege sortieren Listen nicht mehr um (das zerstörte verschachtelte Listen) und probieren mehr JSON-Varianten. Gültige Meldungen wurden sonst abgelehnt.

**update.sh**

- `artisan` fehlte in der Sicherung, obwohl `zuruecksetzen.sh` genau darauf prüft: `sudo bash zuruecksetzen.sh --letzte` brach mit "Sicherung ist unvollständig" ab. Alte Sicherungen bleiben unvollständig – neue nicht.
- Ein fehlgeschlagener Datenbank-Abzug lief als "OK" durch (`set -e` gilt in einem `||`-Zusammenhang nicht) und hinterliess eine leere `.gz`. Der Rückgabewert wird jetzt selbst geprüft, die leere Datei entfernt.
- "Nur die letzten drei Sicherungen behalten" zählte den Verweis `letzte` mit und behielt nur zwei.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

**Bewusst nicht geändert** (im Bericht als Abwägung vermerkt): Aufbewahrung ohne `locked`-Filter, doppeltes Aufräumen um 04:00, API-Schlüssel in der URL, `1,024MB` als englische Tausendertrennung.

## [1.35.2] – 2026-12-08

- `php artisan test` brach mit einem Fatal Error ab: Die Hilfsklasse im Test aus 1.35.1 setzte `Illuminate\Contracts\Cache\Store` von Hand um und es fehlte `touch()`. Sie erbt jetzt von `Illuminate\Cache\ArrayStore` und überschreibt nur `increment()`. Damit fehlt auch nach einem Laravel-Update keine Methode mehr. Betrifft nur die Tests, nicht den Betrieb.

## [1.35.1] – 2026-12-08

Die Zeile "Index-Bewegung" aus 1.34.2 kam nie im Log an. In drei Wochen Betrieb: null Treffer.

- Ursache: `ReleaseIndex::zaehleBewegung()` zählt mit `Cache::increment()` hoch, ohne den Schlüssel vorher anzulegen. Wie sich das verhält, hängt am Zwischenspeicher: Im Arbeitsspeicher und in Dateien wird ein fehlender Schlüssel angelegt, in der Datenbank – unserer Vorgabe – nicht. Dort gibt `increment()` nur `false` zurück und schreibt nichts. Die Zähler blieben also für immer leer, `bewegungsberichtUndReset()` lieferte `null`, und es wurde nie etwas geschrieben.
- Warum es in den Tests durchlief: Tests laufen im Arbeitsspeicher. Dort funktioniert derselbe Code.
- Behoben mit einer gemeinsamen Hilfsmethode `zaehle()`: erst `increment()`, und nur wenn das `false` liefert, einmal `add()` und noch einmal `increment()`. Der Normalfall kostet damit weiterhin eine Abfrage statt zwei – bei über einer Million Index-Bewegungen am Tag ist das der Unterschied.
- Neuer Test: Ein nachgestellter Zwischenspeicher verhält sich beim Hochzählen wie die Datenbank (fehlender Schlüssel wird nicht angelegt). Damit fällt diese Lücke künftig im Test auf, nicht erst nach drei Wochen im Betrieb.
- Dieselbe Stelle im `ReleaseBuilder` war schon richtig gebaut (`add` vor `increment`); sonst ist im Projekt keine weitere betroffen.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag.

## [1.35.0] – 2026-11-19

Gemeldete Releases lassen sich jetzt in die richtige Sektion verschieben – und die Ursache der falschen Einordnung ist behoben.

- **Falsch einsortierte Filme landeten in Audio/MP3.** Die Prüfung "ist das Musik?" sucht vorher nach einem Video-Merkmal. In dieser Liste fehlten Auflösungen ausser 720/1080/2160 (also z.B. `576p`), der Codec `AVC`, und `WEB - DL` mit Leerzeichen um den Bindestrich – `web-?dl` passte nur auf `WEB-DL`. Ein Release wie `Titel.2004.German.AAC.576p.WEB - DL.AVC - Gruppe` hatte damit kein erkanntes Video-Merkmal, und das `AAC` im Namen machte daraus Musik. Dieselbe Lücke steckte ein zweites Mal in der Qualitäts-Prüfung für Filme.
- Beide Listen sind jetzt **eine** gemeinsame Konstante `Categorizer::VIDEO`, damit sie nicht wieder auseinanderlaufen. Ein blosses `WEB` steht bewusst nicht drin: Musik-Releases heissen oft `Artist-Album-WEB-2024-GRP`.
- `Categorizer::VERSION` auf 6 erhöht. `indexer:recategorize --if-changed` läuft alle zehn Minuten und ordnet die betroffenen Releases damit von selbst neu ein – auch die bereits gemeldeten.
- **Admin > Meldungen: Verschieben.** Jede offene Meldung hat jetzt ein Auswahlfeld mit allen Kategorien (nach Hauptkategorie gruppiert) und einen Knopf "Verschieben". Die Meldungen zu diesem Release werden dabei erledigt. In der Zeile stehen jetzt ausserdem die aktuelle Kategorie und, falls gesetzt, der Hinweis "festgehalten".
- **Eine Korrektur hielt bisher nicht.** `ReleaseBuilder::classify()` hat `category_id` gesetzt, BEVOR die `locked`-Prüfung griff: beim nächsten eintreffenden Teil des Releases wurde die Admin-Entscheidung wieder überschrieben. Jetzt bleibt die Kategorie eines festgehaltenen Releases unangetastet – das gilt auch für `indexer:recategorize`, das dieselbe Methode nutzt.
- Verschieben setzt `locked`. Das ist nötig, damit die Korrektur hält, bedeutet aber auch: das Aufräumen fasst dieses Release nicht mehr an und die Prüfung ändert seinen Status nicht mehr. Der Knopf weist darauf hin.
- Neuer Test `tests/Feature/MeldungVerschiebenTest.php` (4 Tests): Verschieben, Ablehnen einer unbekannten Kategorie, Bestand der Korrektur bei neuen Teilen, und dass ohne `locked` weiter automatisch einsortiert wird.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag. Rückweg bleibt reiner Dateitausch.

## [1.34.2] – 2026-11-19

Nachvollziehbarkeit. Am 19.11. waren 3.151 Releases aus dem Suchindex verschwunden, und es liess sich nicht feststellen warum – die Antwort musste muehsam aus `updated_at` rekonstruiert werden. Ursache war kein Datenverlust: Releases fallen aus dem Index, weil die Pruefung sie **umklassifiziert** (Passwort im Archiv gefunden -> `status='passworded'`), nicht weil sie geloescht werden. Nur stand das nirgends.

- **Das Aufräumen schreibt seine Zusammenfassung ins Log.** `$this->info()` geht nur auf die Konsole, und im Zeitplan wird diese Ausgabe verworfen – `grep "Gelöscht:" storage/logs/laravel.log` fand deshalb nie etwas. Jetzt steht nach jedem Lauf eine Zeile `Aufräumen: Gelöscht: …` im Log, beim stündlichen Lauf ebenso.
- In der Tagesmeldung fehlte die Zahl der kleinen verschleierten Releases (`$klein`). Jetzt mit drin.
- **Index-Bewegung wird mitgezählt.** `ReleaseIndex::sync()` weiss bereits, ob ein Release vor und nach dem Speichern im Index ist. Diese Bewegung wird jetzt gezählt, nach Grund getrennt (Passwort, Spam, verschleiert, unvollständig), und die Aufräumrunde schreibt sie ins Log: `Index-Bewegung: 2255 raus (1498 Passwort, 283 Spam), 86 rein.` Damit ist beim nächsten Mal in einer Logzeile ersichtlich, was heute eine Stunde Suche gekostet hat.
- Das Mitzählen laeuft über den Cache und ist in `try/catch` gekapselt: es kann den Crawler nicht aufhalten, auch wenn der Cache ausfällt.
- Neuer Test `tests/Feature/IndexBewegungTest.php` (5 Tests): Zählen beim Hereinkommen, Passwortfund, erneute Verschleierung, kein Bericht ohne Bewegung, Zähler werden zurückgesetzt.

Keine Datenbank-Wanderung, kein neuer .env-Eintrag. Rückweg bleibt reiner Dateitausch.

## [1.34.1] – 2026-11-18

Korrektur am Selbsttest aus 1.34.0. Der Selbsttest hat beim Einspielen fälschlich angeschlagen und 1.34.0 zurückgeholt – die Rücksetzung selbst hat dabei richtig funktioniert, es ist nichts verloren gegangen.

- **Der Datenbank-Test nutzt kein `artisan tinker` mehr.** tinker (psysh) legt sich eine Konfiguration unter `$HOME/.config/psysh` an. Als `www-data` ist das nicht erlaubt, der Befehl meldete deshalb einen Fehler („Writing to directory /var/www/.config/psysh is not allowed"), obwohl die Datenbank völlig in Ordnung war. Jetzt `migrate:status`: liest nur die migrations-Tabelle, braucht kein psysh, verändert nichts.
- Alle artisan-Aufrufe des Selbsttests laufen mit `HOME=/tmp`, damit kein Werkzeug mehr versucht, in das Home von www-data zu schreiben.
- **Die Startseiten-Prüfung warnt nur noch.** Ein 5xx kann auch an nginx, einer anderen Server-Adresse oder einem gerade neu startenden Dienst liegen – also an Dingen, die das Update nicht verursacht hat. Sie löst kein Zurückholen mehr aus.
- Deutlichere Meldung bei einem Fehlschlag: dass der vorherige Stand zurückkommt und nichts verloren ist.

## [1.34.0] – 2026-11-18

Vier Korrekturen im Crawler und am Such-Index. **Keine Datenbank-Wanderung, kein neuer .env-Eintrag** – der Rückweg auf 1.33.0 ist reiner Dateitausch.

- **Such-Index: abgerissene Verbindung wird neu aufgebaut.** Manticore schließt untätige Verbindungen selbst. Der Crawler hielt seine Verbindung aber über die ganze Laufzeit und baute sie nach einem Abriss nie wieder auf – ab dann scheiterte in diesem Prozess *jeder* Index-Eintrag. Erkennbar an der Dauerwarnung „Manticore-Sync fehlgeschlagen … MySQL server has gone away"; die betroffenen Releases fehlten still in der Suche. Echte SQL-Fehler bleiben Fehler.
- **„Lock wait timeout" wird wiederholt.** MariaDB meldet das als SQLSTATE HY000, nicht als 40001. Der Fall fehlte in der Wiederholung, dadurch wurden die Teile eines Blocks verworfen, sobald mehrere Helfer gleichzeitig auf dasselbe Release trafen. Jetzt vier Versuche mit wachsender Pause.
- **Index-Sync läuft nach dem COMMIT.** Der Manticore-Aufruf lief innerhalb der Transaktion, also unter der Zeilensperre des Releases. Bei hängendem Manticore blieb die Zeile bis zum Timeout von 3 Sekunden gesperrt.
- **Header einlesen: eine Abfrage statt hunderter.** Die vorhandenen Releases eines Blocks werden einmal chunkweise nachgeschlagen statt einmal je Release. Gemessen an einem Block mit 20 000 Artikeln: 322 Abfragen vorher, 6 nachher.
- **update.sh prüft sich selbst, solange die Rückholung noch greift.** Am Ende: PHP-Syntax der geänderten Dateien, artisan startet, Datenbank lesbar, Indexer-Befehle ladbar, Startseite ohne Serverfehler. Fällt der Test durch, holt update.sh den vorherigen Stand selbst zurück. Vorher galt ein Update als gelungen, sobald alle Befehle durchliefen – ein Stand, der erst beim Benutzen zerbricht, blieb installiert.
- **zuruecksetzen.sh --letzte** als Weg zurück auf den Stand vor dem letzten Update (`--sicherung` bleibt gültig). Die Sicherung wird vorher auf Vollständigkeit geprüft.

## [1.33.0] – 2026-11-17

- **Kleine verschleierte Releases werden schnell wieder weggeräumt.** Neu `INDEXER_DELETE_OBFUSCATED_SMALL_MB` (50) und `INDEXER_DELETE_OBFUSCATED_SMALL_HOURS` (6): Verschleierte Releases unter 50 MB werden nach 6 Stunden gelöscht statt erst nach 3 Tagen. In Gruppen mit verschleierten Posts kommen davon Zehntausende pro Stunde; ein Film sind sie nie und einen Namen bekommen sie nie.
- Dafür läuft `indexer:cleanup --nur-klein` jetzt stündlich. Das große Aufräumen bleibt wie bisher einmal täglich um 4 Uhr.
- Große verschleierte Releases bleiben unverändert 3 Tage liegen, damit der PreDB-Abgleich Zeit hat, ihnen einen Namen zu geben.

## [1.32.0] – 2026-11-17

- **Blacklist auf vorhandene Releases anwenden.** Neuer Knopf unter Admin > Blacklist: "Als Spam markieren" oder "Löschen". Bisher galten die Regeln nur beim Crawlen, was schon im Index lag, musste von Hand weg.
- Läuft in Häppchen (höchstens 5000 Releases und 25 Sekunden je Klick), damit nichts in eine Zeitüberschreitung läuft. Die Meldung sagt, ob noch weitere da sind.
- Von Hand freigegebene oder markierte Releases (gesperrt) bleiben unberührt.

## [1.31.0] – 2026-11-17

- **Das Prüfen (PAR2/RAR) kommt wieder hinterher.** Es lief alle 15 Minuten mit 100 Releases, also 400 pro Stunde. Sobald verschleierte Releases gespeichert werden, kommen aber Zehntausende pro Stunde herein, und nichts bekam mehr einen Namen. Jetzt:
  - Lauf alle 5 Minuten statt alle 15, Vorgabe 300 statt 100 Releases je Lauf (`INDEXER_INSPECT_PER_RUN`)
  - **Neueste zuerst** statt älteste zuerst: Bei Rückstau bekommen die frischen Releases ihren Namen, alte laufen ohnehin aus.
  - Neu `INDEXER_INSPECT_MIN_MB` (empfohlen 50): Kleine Releases werden gar nicht erst geprüft. In verschleierten Gruppen sind über 97 % der Posts kleiner als 100 MB und können kein Film sein; sie haben bisher die Prüfung der echten Releases verdrängt.
  - Als Spam eingestufte Releases werden nicht mehr geprüft (sie sind unsichtbar und werden ohnehin gelöscht).

## [1.30.0] – 2026-11-17

- **Rollendes Fenster für den Rückstand.** Neu `INDEXER_BACKFILL_ROLLING=true`: Der Rückstand einer Gruppe reicht dann nie weiter zurück als ihre Backfill-Tage. Alles Ältere fällt weg, statt sich für immer anzusammeln. Bei einer Gruppe wie alt.binaries.bloaf, die täglich zig Millionen Artikel bekommt, arbeitet der Crawler sonst ewig an Milliarden alter Artikel.
- Die Backfill-Tage je Gruppe (Admin > Newsgroups) gelten damit nicht mehr nur beim ersten Crawl, sondern dauerhaft. Ausgeschaltet bleibt alles wie bisher.
- `INDEXER_BLIND_POSTS` (aus 1.29.0) bleibt standardmäßig aus. In der Praxis würfeln die Hochlade-Programme den Absender meist pro Artikel neu, nicht pro Upload: dann entsteht aus jedem Artikel ein eigenes Release. Die Funktion hilft nur bei Gruppen, in denen ein Upload einen gemeinsamen Absender hat. Vor dem Einschalten prüfen.

## [1.29.1] – 2026-11-17

- Die neuen Einstellungen aus 1.27.0 bis 1.29.0 fehlten in `env.additions.txt` und wurden deshalb beim Update nicht in die `.env` eingetragen. Jetzt kommen sie mit: `INDEXER_CRAWL_HEAD`, `INDEXER_CRAWL_MINUTES`, `INDEXER_CRAWL_CHUNK`, `INDEXER_CRAWL_HELPERS`, `INDEXER_CRAWL_HELPERS_PER_GROUP` und `INDEXER_BLIND_POSTS`. Vorhandene Werte bleiben unverändert.

## [1.29.0] – 2026-11-17

- **Posts ohne jede Betreff-Information werden erkannt.** In Gruppen wie alt.binaries.bloaf besteht der Betreff nur aus Zufallstext ("0NBSdzb7NeqZZu9mQDePVxZzsBoXwCkaCqoW62nldsFTim3aawejivPs"), ohne Dateinamen und ohne Teilezähler. Der Crawler hat solche Artikel bisher alle weggeworfen, deshalb kam aus diesen Gruppen fast nichts an. Jetzt fasst er sie über den (zufälligen) Absender und die Stunde zu einem Release zusammen; ein Upload über den Stundenwechsel bleibt dabei ein Release.
- **Echte Größe und Dateianzahl kommen aus dem Artikel.** Beim Prüfen lädt der Indexer einen Artikel des Releases und liest den yEnc-Kopf (`=ybegin part=158 total=223 size=... name=...`). Daraus ergeben sich die Dateianzahl und die Größe, mit denen die PreDB das Release benennen kann.
- Geschätzte Werte sind als Schätzung gekennzeichnet (neue Spalte `real_exact`), damit der PreDB-Abgleich dafür die größere Toleranz nimmt (3 % statt 0,5 %). Werte aus der PAR2 bleiben genau wie bisher.
- Gilt für alle Gruppen, auch für später hinzugefügte.
- **Standardmäßig aus.** Zum Einschalten `INDEXER_BLIND_POSTS=true` in die `.env`, danach `php artisan config:clear`. Zusätzlich muss im Admin unter Einstellungen "verschleierte Releases nicht speichern" ausgeschaltet sein, sonst werden die Posts sofort wieder verworfen. `php artisan indexer:status` warnt, wenn beides gegeneinander steht.

## [1.28.0] – 2026-11-16

- **Crawler läuft ohne Leerlauf.** Der Zeitplan startet ihn jetzt jede Minute (läuft schon einer, passiert nichts). Vorher lief er 8 von 20 Minuten: ein Lauf dauerte etwas über 10 Minuten und verpasste damit den nächsten Start.
- **Helfer fürs Nachholen.** Freie Verbindungen (NNTP_CONNECTIONS minus Anzahl Gruppen) lesen zusätzlich den Rückstand, die meisten in der Gruppe mit dem größten Rückstand. Vorgabe: bis zu 8 Helfer, höchstens 5 je Gruppe (`INDEXER_CRAWL_HELPERS`, `INDEXER_CRAWL_HELPERS_PER_GROUP`).
- Jeder Prozess holt sich ein eigenes Stück des Rückstands (500.000 Artikel, `INDEXER_CRAWL_CHUNK`). Wird er beendet oder stürzt ab, geht der ungelesene Rest zurück und wird später gelesen.
- Releases werden unter Zeilensperre geschrieben, damit zwei Prozesse an derselben Gruppe sich keine Teile überschreiben.

## [1.27.0] – 2026-11-16

- **Crawler liest das Neueste zuerst.** Hat eine Gruppe viel nachzuholen (erster Crawl mit vielen Backfill-Tagen, längere Pause), werden zuerst die neuesten 200.000 Artikel gelesen. Der Rückstand wird gemerkt und danach nachgeholt, von neu nach alt. Vorher wurde stur von alt nach neu gelesen: ein Release von gestern kam erst, wenn das ganze Jahr davor fertig war.
- **Kein Lauf blockiert mehr die anderen Gruppen.** Je Lauf und Gruppe wird höchstens 8 Minuten nachgeholt, dann startet der nächste Lauf und liest wieder überall das Neueste. Vorher hielt eine Gruppe im Backfill den ganzen Crawl tagelang fest, und fertige Gruppen bekamen so lange nichts Neues.
- Admin > Newsgroups und `indexer:status` zeigen je Gruppe, wie viele Artikel noch nachzuholen sind.
- Einstellbar in der `.env`: `INDEXER_CRAWL_HEAD` (Vorgabe 200000) und `INDEXER_CRAWL_MINUTES` (Vorgabe 8). Von Hand ohne Zeitgrenze: `php artisan indexer:crawl --group=NAME --minutes=0`.

## [1.26.1] – 2026-11-13

- Fansub-Releases wie `[Gruppe]_Titel_12_DVD_[CRC].mkv ...` werden jetzt erkannt: Titel und Folge werden aus dem Dateinamen statt dem Beschreibungstext gelesen. Dadurch finden sich jetzt auch für diese Anime-Releases Cover und Titel.
- Nach diesem Update werden bisher nicht gefundene Releases einmal automatisch erneut auf Metadaten geprüft (wie bei Kategorie-Regeln schon vorhanden).
- Die Platzhalter-Kategorie im Cover-Kästchen (ohne Cover) wird jetzt gekürzt, damit sie nicht mehr umbricht.

## [1.26.0] – 2026-11-13

- **Breite wählbar**: der Inhalt nutzt jetzt die **ganze Seite** statt mittig auf 1680 px begrenzt zu sein. Unter Admin > Einstellungen > Breite steht die Vorgabe für alle, im Profil kann jeder für sich "Ganze Breite" oder "Mittig" wählen.
- Die Suchleiste oben darf entsprechend breiter werden.

## [1.25.1] – 2026-11-13

- Ist die Datenbank zu groß für einen vollen Abzug (bei dir 18 GB), werden jetzt nur die **größten Tabellen ausgelassen** und alles andere gesichert: Einstellungen, Konten, Kategorien, Gruppen, Merklisten. Vorher gab es in dem Fall gar keinen Abzug. Grenze je Tabelle: `BACKUP_TABLE_MAX_MB` (Vorgabe 200).

## [1.25.0] – 2026-11-13

### Sicherung bei jedem Update
- `update.sh` legt **vor** jeder Änderung eine Sicherung an: Programmcode, Versionsnummer und die Liste der gelaufenen Migrationen unter `/var/backups/drstr4nge/<Zeitpunkt>-v<Version>`.
- Die **Datenbank** wird mitgesichert, solange sie unter 2 GB groß ist (bei Millionen Releases dauert ein Abzug sonst Stunden). Grenze änderbar mit `BACKUP_DB_MAX_MB=...`.
- Bricht das Update ab, wird der alte Programmstand **automatisch zurückgeholt** und gesagt, wie die Datenbank bei Bedarf zurückkommt.
- Von Hand: `sudo bash zuruecksetzen.sh --sicherung` holt den Stand von vor dem letzten Update zurück, `--sicherungen` listet die vorhandenen auf. Es werden die letzten drei behalten.

### Oberfläche
- Releases stehen jetzt als **Karten** statt in einer Tabelle: Cover links, Name mit Schildern, Größe und Datum, rechts NZB. Fehlt ein Cover, steht dort die Kategorie statt eines leeren Kastens.
- **Startseite**: oben ein Kopfbereich mit großer Suche und den vier Kennzahlen, darunter erst die Cover-Reihen und die neuesten Releases.
- **Ragnarök**: Glut-Schimmer im Hintergrund, goldene Kanten an den Flächen und ein Runenband unter den Überschriften.

## [1.24.2] – 2026-11-13

- **Farbige Schilder** an jedem Release: Sprache, Ton, Auflösung, Quelle, HDR, Codec und Folge (S02E11) werden aus dem Namen gelesen und als Chips angezeigt — in jeder Liste und in jedem Design.
- **Startseite**: Suchfeld mit Kategorie-Auswahl und vier Kennzahlen (Releases, heute neu, Gruppen, zuletzt gefunden). Die Gesamtzahl kommt als Schätzung aus der Tabellenstatistik, damit die Seite bei Millionen Releases schnell bleibt; die Werte werden zehn Minuten zwischengespeichert.
- **Ragnarök**: Überschriften in Cinzel, passend zum Banner.

## [1.24.1] – 2026-11-13

- Die Migration für die Design-Wahl brach ab, wenn die Spalte `is_vip` in `users` anders heißt. Die neue Spalte hängt jetzt einfach hinten an.

## [1.24.0] – 2026-11-13

### Designs
- Neues Design **Ragnarök**: dunkler Grund, Glut-Orange, Gold, und oben ein Banner. Das bisherige Design bleibt der **Standard** — es ändert sich nichts, solange niemand umstellt.
- **Admin > Einstellungen > Design**: Vorgabe für die ganze Seite, dazu ein eigenes **Banner** hochladbar (PNG, JPG oder WebP, bis 4 MB, bis 4000 x 1600 Pixel). Ohne eigenes Banner zeigt Ragnarök das mitgelieferte.
- **Profil > Design**: jeder Nutzer wählt für sich selbst "wie vorgegeben", Standard oder Ragnarök. Die eigene Wahl geht vor der Vorgabe.
- Die Designs sind reine Farbsätze über demselben Aufbau. Neue Seiten sehen damit in jedem Design sofort richtig aus; Prüfungen stellen sicher, dass jedes Design alle Farben setzt und keine unbekannten erfindet.

## [1.23.4] – 2026-11-13

### Filme ohne Jahreszahl und falsche Spiele-Treffer
- Ein Film ohne Jahr im Namen (`Christmas.at.the.Plaza...1080p.WEB-DL.H.264-GLOTZE`, viele TV-Filme) landete unter "Sonstiges" oder sogar unter PC/Spiele, weil "Plaza" auch eine Spiele-Gruppe ist. Jetzt reicht ein Video-Merkmal (1080p, x264, WEB-DL, HDTV ...), damit es als Film erkannt wird.
- Spiele-Gruppen, Crack-Wörter und "ISO" ziehen ein Release nur noch dann nach PC, wenn kein Video-Merkmal im Namen steht.

### Sport und Filme sauber getrennt
- Mehrdeutige Kürzel (F1, DTM, WRC, Tennis, Golf, Boxen) landen nur noch dann in TV/Sport, wenn im Namen auch ein Sport-Wort steht (Rennen, Qualifying, Grosser Preis, Spieltag, Finale, Highlights ...). `F1.Der.Film.2025...BluRay` bleibt damit ein Film, `F1.2026.Grosser.Preis.der.USA.Rennen...` ist Sport.
- Sport-Übertragungen bekommen keinen Film- oder Serientitel mehr angehängt. Ein früher falsch zugeordneter Titel (samt Cover) wird beim Neu-Einordnen entfernt.

### Neu-Einordnen bricht nicht mehr ab
- `indexer:recategorize` merkt sich nach jedem Block, wie weit es gekommen ist. Wird es beendet (Neustart, Update, SIGTERM), macht der nächste Lauf **dort weiter** statt von vorne. Vorher begann ein mehrstündiger Durchlauf nach jedem Abbruch wieder bei null.
- Beim Beenden hält der Befehl sauber an und speichert den Stand. Damit verschwindet auch der Log-Eintrag "failed with exit code [143]".
- Im Zeitplan läuft er in Blöcken von 200.000 Releases je Lauf, statt stundenlang am Stück. `--limit` setzt die Blockgröße von Hand.
- Die Regel-Version wird erst gespeichert, wenn der Durchlauf wirklich fertig ist.

## [1.23.2] – 2026-11-13

- **Zeitlimits**: nginx `fastcgi_read_timeout` steht jetzt auf 300 Sekunden, und PHP bekommt dieselbe Grenze (`max_execution_time = 300`, `request_terminate_timeout = 330`, `memory_limit = 512M`). Vorher brach PHP nach 30 Sekunden ab, egal was in nginx stand — das war die eigentliche Ursache für 502/504 auf schweren Seiten.
- Das Update zieht beide Werte auch bei bestehenden Installationen nach.

## [1.23.1] – 2026-11-13

- Die neue Einordnung für Sport und Musik gilt jetzt auch für **vorhandene** Releases: nach dem Update läuft das Neu-Einordnen innerhalb von zehn Minuten von selbst an (`indexer:recategorize --if-changed` im Zeitplan).
- `indexer:recategorize` zeigt den Fortschritt an und sagt am Ende, wie viele Releases tatsächlich die Kategorie gewechselt haben.

## [1.23.0] – 2026-11-12

### Untersektionen im Menü
- **Filme** und **Serien** im Menü sind jetzt Aufklappmenüs mit ihren Unterkategorien (Filme: SD, HD, 4K, BluRay, Anime; Serien: SD, HD, UHD, Sport, Anime, Doku). Alles Weitere (Konsolen, Audio, PC, XXX, Sonstiges) steht unter **Mehr**, nach Hauptkategorie gruppiert.
- Über der Release-Liste stehen **Reiter** für die Unterkategorien der gerade gewählten Hauptkategorie; der aktive ist hervorgehoben.
- Eigene Kategorien aus Admin > Kategorien erscheinen automatisch im Menü und in den Reitern.
- Am Handy stehen die Unterpunkte eingerückt im Burger-Menü.

### Besser einsortiert
- **Sport ohne Folgennummer** (UFC 300, Formel 1, Bundesliga, NFL, MotoGP, Darts ...) landete unter "Sonstiges", jetzt unter TV/Sport.
- **Musik ohne Dateiliste** (`…-FLAC-1991-GRP`, `…-MP3`) landete unter "Sonstiges", jetzt unter Audio/Lossless bzw. Audio/MP3, Hörbücher unter Audio/Hörbücher. Ein Video mit AAC- oder MP3-Ton bleibt ein Film.

## [1.22.0] – 2026-11-12

### Forum entfernt
Das Forum ist wieder aus dem Indexer ausgebaut. Der Indexer ist damit wie vor Version 1.21.0 ein reiner Indexer.

- Seiten unter `/forum`, der Menüpunkt "Forum", der Forum-Admin und der Haken "Forum einschalten" sind weg.
- Die Forum-Befehle (`forum:*`) und ihre Einträge im Zeitplan entfallen.
- Beim Update werden die Forum-Tabellen (`forum_*`) und die Forum-Einstellungen aus der Datenbank entfernt. **Die Beiträge und Themen sind damit gelöscht.** Wer sie behalten will, sichert die Datenbank vor dem Update.
- `install.sh` fragt nicht mehr nach dem Forum, `install-indexer.sh` und `install-indexer-mit-forum.sh` entfallen (es gibt nur noch `install.sh`).
- `FORUM_ENABLED` und `FORUM_BOT_NAME` werden nicht mehr gelesen und können aus der `.env` raus.

## [1.21.0] – 2026-11-11

### Forum eingebaut
Das Forum ist jetzt Teil des Indexers: ein Login, ein Admin, ein Update. Das frühere eigenständige Forum-Projekt entfällt.

- **Forum unter `/forum`**, im Menü neben Start, Releases, Filme, Serien. Ein- und ausschalten unter Admin > Einstellungen ("Forum einschalten"). Aus heißt: Seiten weg, Beiträge bleiben.
- **Alles vom Indexer übernommen:** Konten, Namen, Admin, VIP und Sperren. Kein zweiter Login, kein zweites Passwort, keine zweite 2FA. Wer im Indexer gesperrt wird, ist sofort auch im Forum gesperrt und umgekehrt.
- **Sektionen aus den Kategorien** des Indexers, auch aus eigenen (Admin > Kategorien), mit deutschen Namen. Dazu NEWS, Hilfe und Support, ANIME und Userposts-Bereiche. Alles im Forum-Admin umbenennbar.
- **Neue Releases werden automatisch Themen** (alle 5 Minuten, direkt aus der Datenbank, mit Cover, Jahr und Bewertung). Dasselbe Release von mehreren Indexern ergibt ein Thema mit allen Quellen.
- **Beim Einschalten werden alle vorhandenen Releases nachgeholt** und als Themen angelegt, nicht nur die neuen. Das läuft im Hintergrund (rund 2.000 Releases pro Minute). Stand, Stopp-Knopf und eine kleinere Auswahl (nur mit erkanntem Titel, letzte 30 Tage, letztes Jahr) gibt es im Forum-Admin unter Einstellungen.
- Die automatischen Themen kommen von **DrStr4nge** statt vom "Indexer-Bot". Der Name ist im Forum-Admin unter Einstellungen änderbar.
- **Poster und Newsgroup** stehen im Thema (wer das Release ins Usenet gestellt hat) und im ersten Beitrag.
- **Weitere Indexer** als Quelle eintragbar (Forum-Admin > Indexer), wie bisher.
- Shoutbox, private Nachrichten (verschlüsselt), Support-Tickets, Meldungen, Moderatoren-Rollen, Rechte je Rolle, Doppelkonten-Erkennung, IP-Sperren, verbotene Clients.
- Zeitplan, Aufräumen und Sicherung des Indexers gelten mit. Ein Update bringt das Forum mit, ein eigenes Update-Script gibt es nicht mehr.
- `install.sh` fragt "Forum einschalten?" (Standard: nein).

### Behoben
- Das Nachholen arbeitete sich durch Spam und unvollständige Releases, obwohl die gar nicht gepostet werden: die Auswahl trifft jetzt die Datenbank, dadurch geht es ein Vielfaches schneller. Die Ausgabe nennt außerdem den Grund, wenn ein Release übersprungen wird.
- Das Nachholen kroch durch gelöschte Release-Nummern (im Zähler ging es kaum voran, es entstanden fast keine Themen). Jetzt werden Lücken übersprungen, und es prüft 5.000 statt 2.000 Releases pro Minute.
- "Kategorien abgleichen", "Nutzer abgleichen" und der Haken "Forum einschalten" brachen mit Fehler 500 ab: die Forum-Befehle waren nur in der Konsole angemeldet, nicht im Browser.

### Zurück auf eine frühere Version
- Neu: `sudo bash zuruecksetzen.sh` installiert eine frühere Version (ohne Angabe: die vorige, mit Rückfrage). Daten, Einstellungen und Forum-Beiträge bleiben.

## [1.20.0] – 2026-11-10

### Neu
- PreDB-Import liest jetzt auch SQL-Dumps (mysqldump), z.B. den Monats-Dump von skwirll.com mit über 13 Millionen Pres: `php artisan indexer:pre-import --skwirll` lädt den aktuellen Dump direkt, oder eine heruntergeladene Datei: `php artisan indexer:pre-import /tmp/skwirll.sql.gz`. Vorhandene Einträge bleiben, neue kommen dazu; danach werden Releases verknüpft.
- Installscript fragt am Ende "Forum mitinstallieren?" (Standard: nein). Bei ja kommt das DrStr4nge Forum (eigenes Projekt, Alpha) unter `/forum` dazu, Login mit den Indexer-Konten. Am Indexer-Code ändert sich dadurch nichts. Ohne Rückfragen: `INSTALL_FORUM=ja`, aus einem entpackten Ordner: `FORUM_SRC=/pfad/zum/forum`.
- Startbefehle mit fester Wahl: `install-indexer.sh` (nur Indexer) und `install-indexer-mit-forum.sh` (Indexer mit Forum). Beide starten `install.sh`.
- `update.sh` bringt ein installiertes Forum (`/var/www/forum`) gleich mit auf den neuesten Stand. Auslassen: `FORUM_UPDATE=0`. Fehler beim Forum brechen das Indexer-Update nicht ab.

### Kategorien im Admin
- Neu: Admin > **Kategorien**. Eigene Haupt- und Unterkategorien anlegen (z.B. Movies/3D, Kurse), mit Suchwörtern und Ausnahmen für die Zuordnung. Standard-Kategorien lassen sich umbenennen und um Suchwörter ergänzen, "Zurücksetzen" stellt sie wieder her.
- Eine Unterkategorie bekommt nur Releases, die ohnehin in ihre Hauptkategorie fallen (3D unter Movies nimmt keine Serien). Mit "Nur aus" noch enger: z.B. "Anime German" unter TV nur aus TV/Anime mit den Suchwörtern German, GerSub nimmt nur deutsche Anime-Serien. Eigene Hauptkategorien werden vor den Standard-Regeln geprüft.
- Neue Kategorien erscheinen sofort in Suche, Newznab-API (Sonarr/Radarr, t=caps) und unter Mindestgrößen. Vorhandene Releases werden in den nächsten Minuten neu eingeordnet, nur im betroffenen Bereich (bei neuer Hauptkategorie alle).

### Mindestgröße je Kategorie
- Neu: Admin > **Mindestgrößen**. Für jede Kategorie und Unterkategorie eine eigene Mindestgröße in MB (z.B. Movies/UHD 4000, Audio 20). Leer = Unterkategorie wie die Hauptkategorie. 0 = keine eigene Grenze. Neue Kategorien erscheinen dort automatisch, neue Unterkategorien übernehmen den Wert ihrer Hauptkategorie.
- Filme und Serien unter 120 MB gelten als Spam (z.B. nur Sample, Untertitel oder Fake). Neue werden gar nicht erst angezeigt. Das nächtliche Aufräumen (04:00) löscht alle kleinen Filme und Serien, deren Upload mehr als 6 Stunden her ist (`INDEXER_DELETE_SMALL_HOURS`), auch schon vorhandene und per Backfill gerade erst geholte. Von Hand freigegebene bleiben.
- Standard in der `.env`: `INDEXER_MIN_SIZE_MOVIES_MB=120`, `INDEXER_MIN_SIZE_TV_MB=120` (0 = aus). Werte im Admin gehen vor. Gilt für alle Unterkategorien (HD, SD, UHD, Anime, Doku, Sport ...).

### Sonarr/Radarr
- In der interaktiven Suche ist der Release-Titel jetzt anklickbar: er öffnet die Titelseite im Indexer (ohne erkannten Titel die Suche nach dem Release-Namen). Die API liefert dafür den Info-Link (`<comments>`) mit.

### Behoben
- Betreffs mit dem Dateinamen vorne ohne Anführungszeichen (z.B. `[NFS]Show_S2_11[GerSub][720p][1714697C].rar.vol03+04.PAR2 Show 2 Ep.11 - MKV - Anime German sub yEnc (1/5)`) wurden in viele kleine Releases zerlegt: eins pro Datei (rar, jede PAR2), mit dem ganzen Betreff als Namen. Jetzt wird es ein Release mit sauberem Namen und allen Dateien.
- Fansub-Schreibweise `[Gruppe]Name ... [CRC32]` wird als Anime erkannt.

### Freigegeben
- "Verschleierte Releases nicht speichern" (Admin > Einstellungen, seit 1.17.0) ist kein BETA mehr. Ausschalten weiterhin jederzeit: Haken entfernen und speichern.

## [1.19.0] – 2026-11-06

### Weniger Speicherplatz
- Blacklist-Treffer werden gar nicht mehr gespeichert (`INDEXER_STORE_SPAM=false`, Standard). Releases, die erst beim Fertigwerden als Spam erkannt werden (zu klein, Spam-Wörter), werden ohne Artikel-Liste gespeichert. Die Artikel-Listen von Spam waren bisher der größte Teil der Datenbank.
- Spam wird nach 1 Tag gelöscht statt nach 7 (`INDEXER_DELETE_SPAM_DAYS`).
- Unvollständige Releases werden nach 1 Tag ohne neue Teile gelöscht statt nach 2 (`INDEXER_DELETE_INCOMPLETE_DAYS`); von dir gesperrte Releases bleiben.
- `update.sh` beendet laufende Indexer-Aufgaben (Crawler, Aufräumen, Prüfen usw.) und setzt die Sperren des Zeitplans zurück. Der Zeitplan startet sie innerhalb weniger Minuten mit dem neuen Code neu; das `pkill` von Hand nach einem Update entfällt. Sicherung und Tabellen-Neuaufbau laufen weiter.
- Neuer Befehl `indexer:optimize`: gibt den nach dem Aufräumen frei gewordenen Platz der Tabelle `releases` an die Festplatte zurück. Läuft automatisch nachts um 05:00, höchstens alle 3 Tage (`INDEXER_OPTIMIZE_DAYS`) und nur, wenn mindestens 1 GB und 10 % frei sind. Prüft vorher den freien Plattenplatz und wartet höchstens 60 Sekunden auf die Tabelle, damit der Indexer nie hinter ihm hängt. Abschalten: `INDEXER_OPTIMIZE_AUTO=false`. Von Hand: `php artisan indexer:optimize` (`--force` ohne Mindestmenge). Erkennt Fehler, die MariaDB als Ergebniszeile meldet, und misst die Größe mit aktuellen Werten.
- Neu-Einordnen nach einer Blacklist-Änderung leert die Artikel-Liste von Releases, die dabei zu Spam werden.
- Aufräumen (`indexer:cleanup`) geht jetzt einmal der ID nach durch die Tabelle statt jede Runde von vorne zu suchen: bei Millionen Releases Minuten statt Tage. Zeigt beim Start von Hand den Fortschritt.
- Der nächtliche Aufräum-Lauf startet nicht mehr, solange der vorige noch läuft.
- Hinweis: Ein im Admin freigegebener Spam-Eintrag hat keine Artikel-Liste mehr und ergibt keine NZB. Wer Spam vollständig behalten will: `INDEXER_STORE_SPAM=true`.

### Updates über veröffentlichte Versionen
- `update.sh` installiert jetzt die neueste veröffentlichte Version (neuester Tag), nicht mehr den Zwischenstand von `main`. Der Update-Befehl bleibt gleich.
- Bestimmte Version oder zurück: `sudo UPDATE_VERSION=v1.18.0 bash dsi/update.sh`. Den Stand von `main` gibt es mit `UPDATE_VERSION=main`.
- `install.sh` installiert ebenfalls die neueste veröffentlichte Version (`INSTALL_VERSION=v…` für eine bestimmte, `INSTALL_VERSION=main` für den Stand von `main`).
- Die Version steht nur noch in der Datei `VERSION`; `config/indexer.php` liest sie von dort.

### BETA (noch im Test)
- Admin > Einstellungen: "Verschleierte Releases nicht speichern" (seit 1.17.0). Zurücksetzen: Haken entfernen und speichern. Übersprungenes lässt sich über "Neu einlesen" einer Gruppe nachholen.

## [1.18.0] – 2026-11-02

### Neu
- Neue Kategorien **Movies/Anime** (2100) und **TV/Doku** (5080, Newznab-Standard "TV/Documentary"). Sie erscheinen in der Suche, in der API (`t=caps`) für Sonarr/Radarr und im Forum.
- Anime wird besser erkannt: neben dem Wort "anime" und bekannten Gruppen auch P2P-Namen wie `[Gruppe] … (BD 1080p) [Dual-Audio]` oder mit Multi-Audio, Japanese, OmU. Mit Jahr oder "Movie" und ohne Folge/Staffel = Movies/Anime, sonst TV/Anime.
- Dokus (Doku, Dokumentation, Documentary, Docu, Reportage) landen in TV/Doku.
- Suche: Unterkategorien sind jetzt auswählbar (z.B. Movies/Anime, TV/Doku), gruppiert unter ihrer Hauptkategorie.
- Nach dem Update ordnet `indexer:recategorize` alle vorhandenen Releases einmal automatisch neu ein (innerhalb von 10 Minuten, bei vielen Releases dauert es).

### Geändert
- predb.net: Antwortet die API mit HTTP 403 (gesperrt) oder 429 (zu viele Anfragen), pausiert der Indexer die Abfragen 24 Stunden (`PREDB_API_BLOCK_PAUSE_HOURS`) statt alle 5 Minuten erneut zu fragen. Eine Warnung im Log statt Dauerwarnungen; im Admin unter PreDB steht "pausiert bis ...".
- predb.net wird sparsamer gefragt: Standard 2 Seiten und 5 Einzel-Abfragen pro Lauf, 3 Sekunden Pause (`PREDB_API_PAGES`, `PREDB_API_LOOKUP`, `PREDB_API_PAUSE_MS`).

### Hinweis für Sonarr/Radarr
- Sonarr: 5080 (TV/Doku) bei Bedarf in den Indexer-Kategorien anhaken; Anime nutzt weiter 5070.
- Radarr: Movies/Anime (2100) ist kein Newznab-Standard. Wer "Movies" (2000) sucht, findet sie mit; einzeln anhakbar in den Indexer-Kategorien.

### BETA (noch im Test)
- Admin > Einstellungen: "Verschleierte Releases nicht speichern" (seit 1.17.0). Zurücksetzen: Haken entfernen und speichern.

## [1.17.1] – 2026-11-02

### Geändert
- `indexer:inspect` prüft ein Release erst, wenn es 30 Minuten keine neuen Teile mehr bekommen hat (`INDEXER_INSPECT_DELAY_MINUTES`, 0 = sofort). Frisch hochgeladene PAR2-/RAR-Artikel sind beim Provider oft noch nicht überall angekommen, und pro Release gibt es nur einen Prüfversuch.

## [1.17.0] – 2026-11-02

### Neu (BETA)
- Admin > Einstellungen: "Verschleierte Releases nicht speichern". Der Crawler überspringt neue Releases ohne echten Namen. Datenbank, Aufräumen und Sicherung bleiben dadurch klein. Schon gespeicherte Releases bleiben unberührt, bestehende verschleierte Releases werden weiter ergänzt. Die Seite zeigt, seit wann die Einstellung aktiv ist und wie viele Releases übersprungen wurden.
- Zurücksetzen: Haken entfernen und speichern, dann speichert der Crawler wieder alles. Übersprungenes lässt sich über "Neu einlesen" einer Gruppe nachholen.

## [1.16.0] – 2026-11-01

Ergebnis einer Fehlersuche über den ganzen Code.

### Behoben (wichtig)
- PreDB-Umbenennung konnte ein verschleiertes Release falsch benennen, wenn mehr als 50 Pres in Frage kamen. Die Dateianzahl wird jetzt schon in der Abfrage geprüft, mehr als 50 Treffer gelten als nicht eindeutig.
- Verschleierte Uploads, die über einen Stundenwechsel laufen, wurden in zwei halbe Releases geteilt (nie sichtbar, nach 2 Tagen gelöscht). Sie werden jetzt im noch offenen Release fortgesetzt.
- Crawler blieb dauerhaft an einer Lücke in einer Gruppe hängen, wenn der Usenet-Server einen leeren Bereich mit 423/420 meldet. Die Lücke wird jetzt übersprungen.

### Behoben
- 2FA-Einrichtung brach bei langem Seitennamen oder langer E-Mail mit Fehler 500 ab. Kürzerer QR-Code, notfalls nur der Schlüssel zum Abtippen.
- Steuerzeichen in Release-Namen machten API- und RSS-Antworten ungültig. Sie werden beim Crawlen entfernt und in API/RSS korrekt behandelt.
- API-Suche warf Fehler 500 bei Releases ohne Datum.
- `indexer:recategorize` machte Releases mit unbrauchbarem Namen (z.B. "1") sichtbar.
- Das Datum eines Releases konnte rückwärts springen oder in der Zukunft liegen.
- Gesperrte Accounts werden jetzt überall abgemeldet. Gesperrte Admins kommen nicht mehr in den Admin-Bereich, sich selbst sperren/entsperren geht nicht.
- Übernahme einer hängenden Crawler-Sperre war nicht atomar (zwei Crawls gleichzeitig möglich).
- Netzwerk-Timeouts beendeten `indexer:pre-fetch`, `indexer:tvmaze` und `indexer:pre-import` (bei `--nzedb` fehlten alle folgenden Dumps).
- Eine CSV-Zeile mit zu vielen Feldern beendete den ganzen Dump-Import.
- Leere Temp-Dateien blieben beim Import von .gz-Dumps in /tmp liegen.
- Zwei Sicherungen gleichzeitig (z.B. Doppelklick auf "Jetzt sichern") störten sich. Jetzt läuft immer nur eine.
- Warn-Mails kamen bei pendelnden Werten (z.B. Festplatte genau an der Schwelle) alle 15 Minuten statt höchstens alle 12 Stunden.
- Gruppennamen und IRC-Einstellungen mit Zeilenumbruch werden abgelehnt; NNTP- und IRC-Befehle entfernen Zeilenumbrüche.
- Nach einem APP_KEY-Wechsel überdeckten nicht mehr lesbare Admin-Passwörter die Werte aus der `.env`.
- Leerzeichen am Rand von Passwörtern (Usenet, Mail, MEGA, IRC) werden nicht mehr abgeschnitten.
- Gleichzeitige Downloads konnten das Tageslimit überschreiten.
- VIP-Kauf mit manipulierter Adresse warf Fehler 500.
- Log-Seite im Admin warf Fehler 500 bei manipulierten Parametern.
- Migrationen ließen sich auf SQLite nicht zurückrollen.
- Anleitung: Wiederherstellen auf einem neuen Server übernimmt nur noch den `APP_KEY` (nicht das alte Datenbank-Passwort); doppelter Zeitplan-Eintrag für `indexer:pre-fetch` entfernt.

## [1.15.1] – 2026-11-01

### Behoben
- MEGA ging nicht ("didn't find backend called mega"), weil das rclone-Paket von Ubuntu kein MEGA enthält. `update.sh` und `install.sh` installieren jetzt rclone von rclone.org (Google-Drive-Verbindungen bleiben erhalten). Der Admin zeigt einen klaren Hinweis, falls rclone noch kein MEGA kann.

## [1.15.0] – 2026-11-01

### Neu
- Sicherung nach MEGA (mega.nz): im Admin unter Zugangsdaten > Sicherung mit E-Mail, Passwort und Ordner verbinden. Das Passwort wird nur verschleiert gespeichert, alte Sicherungen werden endgültig gelöscht (nicht im MEGA-Papierkorb).
- Sind Google Drive und MEGA verbunden, lässt sich mit "Als Ziel nutzen" wählen, wohin die Sicherungen gehen

### Geändert
- Google Drive trennen löscht nur noch die Google-Verbindung, andere Verbindungen in der rclone.conf bleiben erhalten

## [1.14.3] – 2026-11-01

### Behoben
- Sicherung brach bei großen Datenbanken ab ("mariadb-dump: Error 2013: Lost connection to server during query when dumping table `releases`"). `mariadb-dump` darf jetzt Zeilen bis 1 GB lesen, und `update.sh`/`install.sh` erhöhen `net_read_timeout`/`net_write_timeout` von MariaDB auf 600 Sekunden (ohne Neustart).

## [1.14.2] – 2026-11-01

### Behoben
- NZB-Dateien waren ungültiges XML, weil Anführungszeichen im Betreff nicht maskiert wurden. Radarr, Sonarr und SABnzbd meldeten "Invalid NZB: Unable to parse". Jetzt werden Anführungszeichen, Steuerzeichen und kaputtes UTF-8 korrekt behandelt; Dateien ohne Teile werden ausgelassen.

## [1.14.1] – 2026-11-01

### Behoben
- "Neu einlesen" im Admin wirkte nicht, solange die Gruppe gerade gecrawlt wurde: der laufende Crawl schrieb seinen Stand wieder drüber. Jetzt hört die Gruppe nach dem aktuellen Block auf und startet beim nächsten Crawl mit dem eingestellten Backfill neu.

## [1.14.0] – 2026-11-01

### Neu
- Backfill-Tage pro Newsgroup: im Admin unter "Newsgroups" hat jede Gruppe ein eigenes Feld "Backfill (Tage)". Leer = allgemeiner Wert (`INDEXER_BACKFILL_DAYS` bzw. Zugangsdaten-Seite), 0 = nach Anzahl (`INDEXER_BACKFILL`). Der Wert gilt beim ersten Crawl einer Gruppe, für schon gelesene Gruppen nach "Neu einlesen".
- Beim Hinzufügen einer Gruppe kann der Backfill direkt mit angegeben werden

### Geändert
- Die Newsgroup-Seite im Admin lädt schneller (Release-Zahlen pro Gruppe werden 5 Minuten zwischengespeichert)

## [1.13.8] – 2026-11-01

### Behoben
- `indexer:inspect` brach mit Fehler ab ("Scheduled command ... failed with exit code 1"), wenn ein einzelnes Release kaputte PAR2-/RAR-Daten hatte oder der Usenet-Server keine weitere Verbindung zuließ. Jetzt wird das Release übersprungen bzw. beim nächsten Lauf neu verbunden, der Grund steht im Log.
- `indexer:inspect` lädt die Releases einzeln statt alle auf einmal (weniger Speicher)

## [1.13.7] – 2026-11-01

### Behoben
- Fehler 500 auf Startseite und Film-/Serien-Seiten ab dem zweiten Aufruf ("incomplete object"): Cover-Reihen und Genres werden als reine Daten zwischengespeichert, weil Laravel keine Objekte im Cache zulässt

## [1.13.6] – 2026-11-01

### Geändert
- Schnellere Seiten bei vielen Releases: neue Datenbank-Indizes für sichtbare Releases (Startseite, Suche, Kategorien, Titel) und die Admin-Release-Liste
- Teure Zählungen (Releases, Pres, User) werden einige Minuten zwischengespeichert, Cover-Reihen der Startseite eine Minute
- Suche zählt höchstens 10.000 Treffer (spart bei sehr vielen Treffern viel Zeit)
- CPU-Anzeige im Admin wartet nicht mehr bei jedem Aufruf eine Viertelsekunde
- `update.sh` stellt Konfiguration, Routen, Ansichten und Events vorab zusammen (`config:cache` usw.)

## [1.13.5] – 2026-11-01

### Behoben
- Riesige Releases (hunderte Teile, Artikel-Liste über 16 MB) ließen sich nicht speichern, und die ganze Newsgroup blieb dabei hängen. Ein Release, das nicht gespeichert werden kann, wird jetzt übersprungen und im Log vermerkt.
- `update.sh` und `install.sh` setzen `max_allowed_packet` von MariaDB auf 64 MB (ohne Neustart)

### Geändert
- Artikel-Listen werden komprimiert gespeichert, etwa 10-mal kleiner. Spart viel Platz in Datenbank und Sicherung.

### Neu
- `indexer:compress-files`: komprimiert die Artikel-Listen vorhandener Releases

## [1.13.4] – 2026-11-01

### Behoben
- `update.sh` leerte den Zwischenspeicher komplett (`optimize:clear`). Dabei gingen Status-Zeiten (letzte Sicherung, letzte Läufe), der Zustand der Überwachung und die Crawl-Sperren verloren. Jetzt werden nur Konfiguration, Routen, Ansichten und Events neu geladen.

## [1.13.3] – 2026-11-01

### Behoben
- Die Sperre gegen doppelte Crawls lief nach 2 Stunden ab. Bei langen Backfills startete der Cronjob deshalb weitere Crawls, die dieselbe Gruppe gleichzeitig lasen. Jetzt gilt die Sperre, solange der Crawl-Prozess lebt, und wird nur nach einem Absturz freigegeben.
- `indexer:status` zeigt nur noch Crawls, die wirklich laufen

## [1.13.2] – 2026-11-01

### Behoben
- Steht der Dateiname ohne Anführungszeichen im Betreff (z.B. `Name - GRP.vol001+002.par2 yEnc (1/3)`), wurde jede Datei ein eigenes Release. Jetzt bilden alle Dateien ein Release, Name in Szene-Schreibweise (`Name-GRP`).

### Neu
- `indexer:repair-split`: führt so zerstückelte Releases aus früheren Crawls zusammen (`--dry-run` zählt nur)

## [1.13.1] – 2026-11-01

### Behoben
- "Allowed memory size exhausted" auf Listen-Seiten bei großen Releases: Admin-Releases, Suche, Startseite, Titelseite, Merkliste, RSS und Mehrfachaktionen laden die Artikel-Liste der Releases nicht mehr mit (vorher bis zu 100 MB für 50 Releases, jetzt etwa 2 MB)
- "Poster sperren" für alle Treffer liest nur noch die ersten 500 Poster aus der Datenbank

## [1.13.0] – 2026-10-31

### Neu
- `indexer:pre-import`: PreDB-Dumps einspielen, mit `--nzedb` alle Tages-Dumps von github.com/nZEDb/nZEDbPre_Dumps (2014 bis Juni 2024), `--since` für ein Startdatum; auch eigene Dateien (nZEDb-Format oder CSV), Ordner und URLs. Vorhandene Einträge bleiben, danach werden Releases verknüpft.

## [1.12.2] – 2026-10-31

### Geändert
- Alte Sicherungen werden in Google Drive endgültig gelöscht statt in den Papierkorb verschoben (der belegt sonst noch 30 Tage Speicherplatz)

## [1.12.1] – 2026-10-31

### Behoben
- Sicherung brach mit "set: Illegal option -o pipefail" ab (Ubuntu nutzt für sh dash statt bash)

## [1.12.0] – 2026-10-31

### Neu
- **Zugangsdaten im Admin:** Usenet, TMDB, Mail, Warn-Empfänger, NOWPayments und Sicherung ohne `.env` eintragen, mit Verbindungs- und Mail-Test
- **Tägliche Sicherung** (Datenbank, `.env`, Logo), 7 Tage aufbewahrt, auf Wunsch zusätzlich nach **Google Drive** (rclone, im Admin verbinden) oder auf einen zweiten Server
- **Zwei-Faktor-Anmeldung** für Admins mit QR-Code und Wiederherstellungscodes, optional Pflicht
- **Überwachung mit Warn-Mails:** Crawler steht, IRC getrennt, Festplatte voll, Sicherung fehlt; Mail auch, wenn es wieder läuft
- **Log im Admin:** Warnungen und Fehler mit Details, Suche und Filter
- `indexer:status`: was gerade läuft, Stand je Gruppe, letzte Läufe; Sperre gegen doppelten Crawl (`--unlock` nach Absturz)
- **Verschleierte Releases über die PreDB benennen** (echte Größe/Dateien aus PAR2, nur eindeutige Treffer)
- **TVmaze:** TVDB-/TVmaze-IDs für Serien, `tvmazeid` in der Newznab-API
- **Merkliste** und **RSS-Feeds** pro User (neu, Merkliste, Kategorien)
- **Releases melden**, Admin-Seite Meldungen
- Betrieb-Kacheln in der Admin-Übersicht
- `update.sh`: Update mit einem Befehl von GitHub; `install.sh` fragt Usenet, TMDB, IRC-Nick, Mail und Google Drive gleich mit ab
- Zeitplan in eigener Datei (`routes/indexer-schedule.php`), kommt mit jedem Update mit

### Geändert
- Neue oder gelöschte Blacklist-Regeln gelten nach spätestens 10 Minuten auch für vorhandene Releases
- Anzeige und Zeitplan in deutscher Zeit (`INDEXER_TIMEZONE`), gespeichert wird weiter in UTC
- "Passwort vergessen", "Neues Passwort", E-Mail bestätigen und "Profil & Passwort" im dunklen Design

## [1.11.1] – 2026-10-31

### Behoben
- Häkchen in Kästchen (Einstellungen, Mehrfachauswahl, Login) waren im dunklen Design unsichtbar

## [1.11.0] – 2026-10-31

### Neu
- Pre-Daten: IRC-Scraper für `#PreNNTmux` und `#nZEDbPRE` (synIRC) als Dienst `drstr4nge-pre`, verbindet sich selbst neu
- Pre-Daten von predb.net, alle 5 Minuten, dazu Nachschlagen von Releases ohne Pre
- Pre-Daten aus RSS-Feeds (`PRE_RSS_FEEDS`, Standard predb.me)
- IRC-Einstellungen im Admin (Server, Port, TLS, Nick, Kanäle, an/aus), der Dienst verbindet ohne Neustart neu
- Releases zeigen "Pre vor X" und Nukes, Admin-Seite **PreDB** mit Suche und Scraper-Status
- Befehle `indexer:pre-irc`, `indexer:pre-fetch`, `indexer:pre-match`

## [1.10.1] – 2026-10-31

### Behoben
- Trennt der Usenet-Server die Verbindung mitten im Abruf, verbindet der Crawler neu und holt den Block noch einmal (bis zu 3 Versuche). Vorher brach der ganze Crawl mit "Connection reset by peer" ab.
- Ein abgebrochener Header-Abruf wird nicht mehr halb gespeichert. Vorher konnten dabei Artikel übersprungen werden.

## [1.10.0] – 2026-10-31

### Neu
- Backfill nach Tagen: `INDEXER_BACKFILL_DAYS` (z.B. 60). Der Crawler sucht für jede Gruppe selbst den Artikel, ab dem gelesen wird.
- Admin-Übersicht zeigt die Server-Auslastung: CPU, RAM, Swap, Speicherplatz und Laufzeit, aktualisiert alle 5 Sekunden.

## [1.9.0] – 2026-10-31

### Neu
- Neuer Name: **DrStr4nge Indexer**, Version in Fußzeile und Admin-Übersicht
- Registrierung mit drei Modi (offen, nur mit Einladungscode, geschlossen), Einladungscodes im Admin, Rate-Limit und Bot-Falle
- Login und Registrierung im dunklen Design, Link zur Registrierung auf der Login-Seite
- Zahlung über **NOWPayments** (z.B. Monero, ohne eigenen Node), wählbar per `PAYMENT_PROVIDER`; Rückmeldungen per Signatur geprüft
- Lizenz: GNU GPL-3.0
- Anleitung neu gegliedert (`docs/ANLEITUNG.md`) mit Abschnitt zur Fehlersuche, Screenshots, Changelog

### Geändert
- Blacklist-Namensregeln greifen erst, wenn der echte Name eines Releases bekannt ist
- VIP-Gutschrift gemeinsam für BTCPay und NOWPayments, doppelte Rückmeldungen verlängern nur einmal
- Rückmelde-Adresse für Zahlungen kommt fest aus `APP_URL`

## [1.8.0]

### Neu
- Seiten **Filme** und **Serien** mit Karten: Cover, Jahr, Bewertung, IMDb/TMDB-Links, Inhalt, Genre, Regie, Darsteller und Releases
- TMDB liefert zusätzlich Genre, Regie (bei Serien: Erfinder) und Darsteller; bekannte Titel werden automatisch nachgeladen
- Admin: Releases mit Mehrfachauswahl, Suche, "auf alle Treffer anwenden" und "Poster sperren"
- Automatisches Löschen verschleierter Releases ohne Namen und passwortgeschützter Releases (einstellbar)

## [1.7.0]

### Neu
- Verbindungstest `indexer:test-nntp` mit verständlichen Fehlermeldungen
- Mehrere NNTP-Verbindungen gleichzeitig (`NNTP_CONNECTIONS`), eine Newsgroup je Verbindung
- Neuer Betreff-Parser: versteht auch Größenangaben und Platzhalter im Betreff, Latin-1 wird nach UTF-8 umgewandelt
- Admin: Newsgroup "Neu einlesen"

### Behoben
- Fehler 500 beim Vergeben von VIP (Carbon 3 verlangt Zahlen)
- Fehler 500 beim VIP-Kauf ohne eingerichtete Zahlung
- Logo und Cover nicht sichtbar bei abweichender Adresse; Warnung bei fehlendem `storage:link`
- Eine fehlerhafte Newsgroup stoppt den Crawler nicht mehr
- Lange Wartezeit, wenn der Usenet-Server nicht antwortet

## [1.6.0]

### Neu
- Dunkles Design mit orangem Akzent, Navigation mit Suche, Handy-Ansicht
- Startseite mit Cover-Reihen, Detailseite pro Film/Serie, Konto-Seite
- Admin-Einstellungen: Name der Seite und Logo-Upload

## [1.5.0]

### Neu
- `install.sh`: Installation auf Ubuntu 24.04 mit einem Befehl (PHP 8.5, Composer, Node.js, MariaDB, Nginx, optional Manticore und SSL)

### Behoben
- Manticore-Installation (nur Paket `manticore`, nicht zusätzlich `manticore-extra`)

## [1.4.0]

### Neu
- Optionale Volltextsuche mit **Manticore Search**, automatischer Rückfall auf MySQL
- Ausgelegt auf **PHP 8.5**

## [1.3.0]

### Neu
- Austauschbare Metadaten-Quelle (`METADATA_PROVIDER`)

## [1.2.0]

### Neu
- Metadaten von TMDB inkl. IMDb- und TVDB-ID, Cover als WebP
- Newznab-Suche über `imdbid`, `tmdbid`, `tvdbid`

## [1.1.0]

### Neu
- Kategorien nach Newznab, Erkennung verschleierter Namen über PAR2, Passwort-Erkennung für RAR
- Spam-Erkennung und Blacklist, automatisches Aufräumen, Rate-Limit für die API, Tests

## [1.0.0]

### Neu
- Crawler, Releases, NZB-Export, Newznab-API
- User- und Admin-Bereich, VIP-Zugang per Krypto-Zahlung über BTCPay Server
