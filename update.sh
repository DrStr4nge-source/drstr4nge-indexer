#!/usr/bin/env bash
# DrStr4nge Indexer: Update einer bestehenden Installation.
#   cd /tmp && rm -rf dsi && git clone -q https://github.com/DrStr4nge-source/drstr4nge-indexer.git dsi && sudo bash dsi/update.sh
# Installiert die neueste veröffentlichte Version (neuester Tag), nicht den Zwischenstand von main.
# Bestimmte Version (auch zurück):  ... && sudo UPDATE_VERSION=v1.18.0 bash dsi/update.sh
# Daten, .env, Logo und Cover bleiben erhalten. config/indexer.php wird überschrieben.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Aus einem Git-Klon: auf die veröffentlichte Version (Tag) wechseln und das update.sh dieser Version starten.
# Aus einer ZIP-Datei (Testversion, kein .git): so wie sie ist.
if [[ -z "${DSI_TAG_DONE:-}" && -d "$SCRIPT_DIR/.git" && "${UPDATE_VERSION:-}" != "main" ]]; then
    git -C "$SCRIPT_DIR" fetch -q --tags origin 2>/dev/null || true
    TAG="${UPDATE_VERSION:-$(git -C "$SCRIPT_DIR" tag -l 'v*' --sort=-v:refname | head -n1)}"
    if [[ -z "$TAG" ]]; then
        echo "Keine veröffentlichte Version (Tag) gefunden, nehme den aktuellen Stand." >&2
    else
        [[ "$TAG" == v* ]] || TAG="v$TAG"
        git -C "$SCRIPT_DIR" rev-parse -q --verify "refs/tags/$TAG" >/dev/null || { echo "Version $TAG gibt es nicht. Vorhandene: $(git -C "$SCRIPT_DIR" tag -l 'v*' --sort=-v:refname | head -n5 | tr '\n' ' ')" >&2; exit 1; }
        git -C "$SCRIPT_DIR" -c advice.detachedHead=false checkout -q "$TAG"
        if [[ -f "$SCRIPT_DIR/VERSION" && "v$(tr -d '[:space:]' < "$SCRIPT_DIR/VERSION")" != "$TAG" ]]; then
            echo "Achtung: Datei VERSION ($(cat "$SCRIPT_DIR/VERSION")) passt nicht zum Tag $TAG." >&2
        fi
        # Das Skript dieser Version ausführen (bash liest Skripte zeilenweise, darum neu starten)
        DSI_TAG_DONE=1 exec bash "$SCRIPT_DIR/update.sh" "$@"
    fi
fi
# Funktionen und Standardwerte aus install.sh (ohne die Installation zu starten)
# shellcheck disable=SC1091
source "$SCRIPT_DIR/install.sh"

# Datenbank sichern, wenn sie klein genug ist (sonst dauert es zu lange)
backup_database() {
    local ziel="$1" name benutzer pass host max mb
    max="${BACKUP_DB_MAX_MB:-2048}"
    name="$(grep -m1 '^DB_DATABASE=' "$APP_DIR/.env" | cut -d= -f2- | tr -d '"'"'"'')"
    benutzer="$(grep -m1 '^DB_USERNAME=' "$APP_DIR/.env" | cut -d= -f2- | tr -d '"'"'"'')"
    pass="$(grep -m1 '^DB_PASSWORD=' "$APP_DIR/.env" | cut -d= -f2- | tr -d '"'"'"'')"
    host="$(grep -m1 '^DB_HOST=' "$APP_DIR/.env" | cut -d= -f2- | tr -d '"'"'"'')"
    [[ -n "$name" ]] || { warn "Keine Datenbank in der .env gefunden"; return 1; }
    local -x MYSQL_PWD="$pass"   # nicht als Argument: das sähe jeder Benutzer des Servers in "ps"
    mb="$(mysql -N -B -h "${host:-127.0.0.1}" -u "$benutzer" -e \
        "select round(sum(data_length+index_length)/1024/1024) from information_schema.tables where table_schema='$name'" 2>/dev/null || echo '')"
    if [[ -z "$mb" ]]; then
        warn "Größe der Datenbank nicht feststellbar, Abzug übersprungen"
        return 1
    fi
    local dump ohne=() gross
    dump="$(command -v mariadb-dump || command -v mysqldump)"
    [[ -n "$dump" ]] || { warn "Weder mariadb-dump noch mysqldump gefunden"; return 1; }

    if (( mb > max )); then
        # Zu groß für alles: die riesigen Tabellen (Releases) auslassen und den Rest sichern.
        # Einstellungen, Konten, Kategorien, Gruppen und Merklisten sind das, was ein Update anfasst;
        # Releases holt der Crawler notfalls wieder.
        while read -r gross; do
            [[ -n "$gross" ]] && ohne+=("--ignore-table=$name.$gross")
        done < <(mysql -N -B -h "${host:-127.0.0.1}" -u "$benutzer" -e \
            "select table_name from information_schema.tables where table_schema='$name' and (data_length+index_length)/1024/1024 > ${BACKUP_TABLE_MAX_MB:-200} order by data_length desc" 2>/dev/null || true)
        if ((${#ohne[@]} == 0)); then
            warn "Datenbank ist ${mb} MB (Grenze ${max} MB): kein Abzug. Mit BACKUP_DB_MAX_MB=... erzwingbar."
            printf 'uebersprungen: %s MB\n' "$mb" > "$ziel/datenbank.txt"
            return 0
        fi
        printf '%s\n' "${ohne[@]}" | sed 's/--ignore-table=/ausgelassen: /' > "$ziel/datenbank-ausgelassen.txt"
        # Rückgabewert selbst prüfen: Die Funktion wird mit "|| warn" aufgerufen, und in einem
        # ||-Zusammenhang gilt set -e nicht. Ein fehlgeschlagener Abzug lief sonst als "OK" durch
        # und hinterliess eine leere .gz - die Sicherung war wertlos und keiner hat es gemerkt.
        if ! "$dump" --single-transaction --quick --no-tablespaces "${ohne[@]}" -h "${host:-127.0.0.1}" -u "$benutzer" "$name" \
            | gzip > "$ziel/datenbank-ohne-releases.sql.gz"; then
            rm -f "$ziel/datenbank-ohne-releases.sql.gz"
            warn "Abzug der Datenbank fehlgeschlagen (${mb} MB, Tabellen ausgelassen)"
            return 1
        fi
        ok "Datenbank ist ${mb} MB: die ${#ohne[@]} größten Tabellen ausgelassen, der Rest ist gesichert (Einstellungen, Konten, Kategorien ...)"
        return 0
    fi

    if ! "$dump" --single-transaction --quick --no-tablespaces -h "${host:-127.0.0.1}" -u "$benutzer" "$name" | gzip > "$ziel/datenbank.sql.gz"; then
        rm -f "$ziel/datenbank.sql.gz"
        warn "Abzug der Datenbank fehlgeschlagen (${mb} MB)"
        return 1
    fi
    ok "Datenbank gesichert (${mb} MB)"
}

# Prüft, ob der neue Stand wirklich läuft. Gibt 1 zurück, wenn etwas Grundlegendes kaputt ist.
# Absichtlich sparsam: nur Dinge, die immer gehen müssen, und nichts, was Daten verändert.
selbsttest() {
    local fehler=0 ausgabe
    info "Selbsttest des neuen Stands"

    # 1. Alle geänderten PHP-Dateien müssen syntaktisch heil sein
    if command -v php >/dev/null; then
        while read -r f; do
            [[ -n "$f" ]] || continue
            if ! ausgabe="$(php -l "$f" 2>&1)"; then
                warn "Syntaxfehler in ${f#$APP_DIR/}: $ausgabe"
                fehler=1
            fi
        done < <(find "$APP_DIR/app" "$APP_DIR/config" -name '*.php' -newer "$APP_DIR/VERSION" 2>/dev/null)
    fi

    # 2. Laravel muss starten und die Konfiguration lesen können
    if ! ausgabe="$(cd "$APP_DIR" && sudo -u "$WEB_USER" env HOME=/tmp php artisan --version 2>&1)"; then
        warn "artisan startet nicht: $ausgabe"
        fehler=1
    fi

    # 3. Die Datenbank muss erreichbar sein.
    #    Bewusst NICHT über "artisan tinker": tinker (psysh) will sich eine Konfiguration unter
    #    $HOME/.config/psysh anlegen. Als www-data ist das nicht erlaubt, der Befehl meldet dann
    #    einen Fehler, obwohl die Datenbank in Ordnung ist. migrate:status liest nur die
    #    migrations-Tabelle, braucht kein psysh und verändert nichts.
    if ! ausgabe="$(cd "$APP_DIR" && sudo -u "$WEB_USER" env HOME=/tmp php artisan migrate:status 2>&1)"; then
        warn "Datenbank nicht erreichbar: $ausgabe"
        fehler=1
    fi

    # 4. Die Indexer-Befehle müssen sich laden lassen. Nur --help: das baut die Klasse auf,
    #    führt aber nichts aus. (--unlock wäre falsch gewesen: das löst laufende Crawl-Sperren.)
    for befehl in indexer:crawl indexer:cleanup indexer:inspect indexer:search-index; do
        if ! ausgabe="$(cd "$APP_DIR" && sudo -u "$WEB_USER" env HOME=/tmp php artisan "$befehl" --help 2>&1)"; then
            warn "$befehl nicht aufrufbar: $ausgabe"
            fehler=1
        fi
    done

    # 5. Startseite: nur ein Hinweis, KEIN Grund zum Zurückholen.
    #    Ein 5xx kann auch an nginx, einer anderen Server-Adresse oder einem Dienst liegen,
    #    der gerade neu startet - also an Dingen, die das Update nicht verursacht hat.
    if command -v curl >/dev/null; then
        local code
        code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "http://127.0.0.1/" 2>/dev/null || echo 000)"
        if [[ "$code" =~ ^5 ]]; then
            warn "Hinweis: Startseite antwortet mit HTTP $code. Bitte im Browser prüfen."
        fi
    fi

    if [[ $fehler -eq 0 ]]; then
        ok "Selbsttest bestanden"
        return 0
    fi
    warn "Selbsttest NICHT bestanden. Der vorherige Stand wird gleich zurückgeholt."
    warn "Nach dem Zurückholen laeuft wieder die alte Version - es ist nichts verloren."
    return 1
}

# Code aus einer Sicherung zurückholen
restore_snapshot() {
    local snap="$1"
    [[ -d "$snap/code" ]] || { warn "Keine Sicherung zum Zurückholen in $snap"; return 1; }
    warn "Update fehlgeschlagen. Hole den vorherigen Stand zurück ..."
    [[ -d "$snap/code/vendor" ]] && rm -rf "$APP_DIR/vendor"   # Pakete ganz ersetzen, nicht mischen
    cp -a "$snap/code/." "$APP_DIR/"
    rm -f "$APP_DIR/bootstrap/cache/packages.php" "$APP_DIR/bootstrap/cache/services.php"
    (cd "$APP_DIR" && php artisan config:clear >/dev/null 2>&1; php artisan view:clear >/dev/null 2>&1) || true
    chown -R "$WEB_USER:$WEB_USER" "$APP_DIR" 2>/dev/null || true
    systemctl reload "php${PHP_VERSION}-fpm" 2>/dev/null || true
    warn "Der alte Programmstand ist wieder da (Version $(cat "$snap/VERSION-vorher" 2>/dev/null || echo '?'))."
    if [[ -f "$snap/datenbank.sql.gz" ]]; then
        warn "Die Datenbank wurde NICHT zurückgespielt. Falls nötig:"
        warn "  gunzip -c $snap/datenbank.sql.gz | mysql -u <benutzer> -p <datenbank>"
    fi
    exit 1
}

# Laravel und die übrigen Pakete auf den neuesten Stand innerhalb ihrer Hauptversion bringen (Sicherheits-Updates).
# Klappt das nicht, kommen die alten Pakete zurück und das Update läuft normal weiter.
update_packages() {
    command -v composer >/dev/null || { warn "composer fehlt, Pakete nicht aktualisiert"; return 0; }
    [[ "${SKIP_PACKAGES:-0}" == 1 ]] && { warn "Pakete nicht aktualisiert (SKIP_PACKAGES=1)"; return 0; }
    info "Pakete aktualisieren (Laravel und Zubehör, dauert ein paar Minuten)"
    cp -a "$APP_DIR/vendor" "$SNAP/code/vendor" || { warn "Kein Platz für die Sicherung der Pakete, nicht aktualisiert"; rm -rf "$SNAP/code/vendor"; return 0; }
    local ohne_dev=() log="$SNAP/pakete.log"
    [[ -d "$APP_DIR/vendor/laravel/breeze" || -d "$APP_DIR/vendor/phpunit" ]] || ohne_dev=(--no-dev)
    if (cd "$APP_DIR" && sudo -u "$WEB_USER" env HOME=/tmp COMPOSER_HOME="/tmp/.composer-$WEB_USER" COMPOSER_DISCARD_CHANGES=true \
            timeout 900 composer update --with-all-dependencies --no-interaction --no-progress "${ohne_dev[@]}") >"$log" 2>&1 \
        && (cd "$APP_DIR" && sudo -u "$WEB_USER" env HOME=/tmp php artisan --version) >>"$log" 2>&1; then
        ok "Pakete aktuell ($(grep -cE '^ +- Upgrading .*=>.*\)$' "$log" || true) aktualisiert)"
    else
        rm -rf "$APP_DIR/vendor"
        cp -a "$SNAP/code/vendor" "$APP_DIR/vendor"
        cp -a "$SNAP/code/composer.lock" "$SNAP/code/composer.json" "$APP_DIR/" 2>/dev/null || true
        warn "Pakete ließen sich nicht aktualisieren, die alten sind wieder da. Grund: $log"
    fi
}

update_main() {
    [[ $EUID -eq 0 ]] || die "Bitte mit sudo starten: sudo bash update.sh"
    [[ -f "$APP_DIR/artisan" && -f "$APP_DIR/.env" ]] || die "Keine Installation in $APP_DIR gefunden. Anderer Ordner: APP_DIR=/pfad sudo -E bash update.sh"
    local old new
    old="$(tr -d '[:space:]' < "$APP_DIR/VERSION" 2>/dev/null || grep -oP "'version'\s*=>\s*'\K[^']+" "$APP_DIR/config/indexer.php" 2>/dev/null || echo '?')"
    new="$(cat "$SCRIPT_DIR/VERSION" 2>/dev/null || echo '?')"
    info "Update DrStr4nge Indexer $old -> $new ($APP_DIR)"

    # ---------- Sicherung vor dem Update ----------
    # Der Programmcode wird immer gesichert (klein und schnell). Die Datenbank nur,
    # wenn sie klein genug ist; bei Millionen Releases dauert ein Abzug sonst Stunden.
    BACKUP_DIR="${BACKUP_DIR:-/var/backups/drstr4nge}"
    SNAP="$BACKUP_DIR/$(date +%Y-%m-%d_%H%M%S)-v$old"
    info "Sicherung anlegen"
    mkdir -p "$SNAP"
    chmod 700 "$BACKUP_DIR" "$SNAP"   # enthält Konten und API-Keys
    local p
    # artisan gehört dazu: zuruecksetzen.sh prüft die Sicherung auf VERSION UND artisan
    for p in "${OVERLAY_DIRS[@]}" public/img VERSION artisan composer.json composer.lock bootstrap/providers.php; do
        [[ -e "$APP_DIR/$p" ]] || continue
        mkdir -p "$SNAP/code/$(dirname "$p")"
        cp -a "$APP_DIR/$p" "$SNAP/code/$(dirname "$p")/"
    done
    (cd "$APP_DIR" && php artisan migrate:status 2>/dev/null | tail -n +3 > "$SNAP/migrationen.txt") || true
    printf '%s\n' "$old" > "$SNAP/VERSION-vorher"
    backup_database "$SNAP" || warn "Datenbank nicht gesichert (siehe oben). Der Code ist gesichert."
    ln -sfn "$SNAP" "$BACKUP_DIR/letzte"
    ok "Sicherung: $SNAP"
    # Bei einem Abbruch den Code automatisch zurückholen
    trap 'restore_snapshot "$SNAP"' ERR

    # Nur die letzten drei Sicherungen behalten
    local alt
    # find statt ls: "ls -1dt */" zählt den Verweis "letzte" mit, dadurch blieben nur zwei übrig
    while read -r alt; do [[ -n "$alt" ]] && rm -rf "$alt"; done < <(
        find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\n' 2>/dev/null \
            | sort -rn | cut -d' ' -f2- | tail -n +4)

    info "Dateien kopieren"
    local d
    for d in "${OVERLAY_DIRS[@]}"; do
        mkdir -p "$APP_DIR/$d"
        cp -a "$SCRIPT_DIR/$d/." "$APP_DIR/$d/"
    done
    # Mitgelieferte Bilder (z. B. das Ragnarök-Banner)
    if [[ -d "$SCRIPT_DIR/public/img" ]]; then
        mkdir -p "$APP_DIR/public/img"
        cp -a "$SCRIPT_DIR/public/img/." "$APP_DIR/public/img/"
    fi
    cp -a "$SCRIPT_DIR/VERSION" "$APP_DIR/VERSION"
    cp -a "$SCRIPT_DIR/docs/ANLEITUNG.md" "$APP_DIR/README-INDEXER.md" 2>/dev/null || true
    add_schedule "$APP_DIR/routes/console.php"
    add_provider "$APP_DIR/bootstrap/providers.php"
    ok "Dateien kopiert, Zeitplan aktualisiert"

    info "Neue Einstellungen in die .env übernehmen"
    make_env_tool
    trap 'rm -f "$ENV_TOOL"' EXIT
    merge_env_additions
    ok ".env ergänzt (vorhandene Werte unverändert)"

    info "Datenbank und Zwischenspeicher"
    if command -v mysql >/dev/null; then tune_mariadb && ok "MariaDB: max_allowed_packet 64 MB, Timeouts 600 s"; fi
    chown -R "$WEB_USER:$WEB_USER" "$APP_DIR"
    chmod 640 "$APP_DIR/.env"
    # Zwischenspeicher der alten Version weg, sonst sucht Laravel nach Paketen, die es nicht mehr gibt
    rm -f "$APP_DIR/bootstrap/cache/packages.php" "$APP_DIR/bootstrap/cache/services.php"
    update_packages
    (cd "$APP_DIR" && sudo -u "$WEB_USER" php artisan migrate --force \
        && sudo -u "$WEB_USER" php artisan config:clear && sudo -u "$WEB_USER" php artisan route:clear \
        && sudo -u "$WEB_USER" php artisan view:clear && sudo -u "$WEB_USER" php artisan event:clear)
    # Kein optimize:clear/cache:clear: im Cache stehen Status, Sicherungszeit, Überwachung und Crawl-Sperren
    # Konfiguration, Routen, Ansichten und Events vorab zusammenstellen: jede Seite lädt schneller
    (cd "$APP_DIR" && sudo -u "$WEB_USER" php artisan config:cache && sudo -u "$WEB_USER" php artisan route:cache \
        && sudo -u "$WEB_USER" php artisan view:cache && sudo -u "$WEB_USER" php artisan event:cache) >/dev/null \
        || { warn "Zwischenspeichern nicht möglich, läuft trotzdem (nur etwas langsamer)"; (cd "$APP_DIR" && sudo -u "$WEB_USER" php artisan config:clear && sudo -u "$WEB_USER" php artisan route:clear) >/dev/null; }
    chmod 640 "$APP_DIR/bootstrap/cache/config.php" 2>/dev/null || true   # enthält die Zugangsdaten aus der .env
    ok "Datenbank aktuell"

    # Laufende Aufgaben mit altem Code beenden; der Zeitplan startet sie innerhalb weniger Minuten mit dem neuen Code neu.
    # Sicherung und Tabellen-Neuaufbau laufen weiter (Abbruch würde Arbeit verwerfen). Crawl-Sperren lösen sich von selbst
    # (tote Prozesse), die Sperren des Zeitplans werden zurückgesetzt, damit nichts tagelang blockiert bleibt.
    if pkill -f "artisan indexer:(crawl|cleanup|inspect|recategorize|metadata|tvmaze|pre-fetch|pre-match|pre-deobfuscate|health)( |$)" 2>/dev/null; then
        ok "Laufende Indexer-Aufgaben beendet, starten mit dem neuen Code neu"
    fi
    (cd "$APP_DIR" && sudo -u "$WEB_USER" php artisan schedule:clear-cache) >/dev/null 2>&1 || true

    # Werkzeuge für Sicherung (rsync, rclone für Google Drive und MEGA)
    if ! command -v rsync >/dev/null; then
        apt-get install -y rsync >/dev/null && ok "rsync installiert" || warn "rsync nicht installiert (nur für Kopie auf zweiten Server nötig)"
    fi
    # Links in Mails ("Passwort vergessen") kommen fest aus APP_URL
    local adresse; adresse="$(grep -m1 '^APP_URL=' "$APP_DIR/.env" | cut -d= -f2- | tr -d '"'"'")"
    case "$adresse" in
        ''|*localhost*|*127.0.0.1*) warn "APP_URL in der .env ist \"${adresse:-leer}\". Trag dort deine öffentliche Adresse ein, sonst stimmen die Links in Mails nicht." ;;
        *) ok "Links in Mails zeigen auf: $adresse" ;;
    esac
    # bsdtar packt RAR-Archive mit gesammelten NZBs aus (ZIP kann PHP selbst)
    if ! command -v bsdtar >/dev/null; then
        apt-get install -y libarchive-tools >/dev/null 2>&1 && ok "bsdtar installiert (RAR beim NZB-Import)" || warn "bsdtar nicht installiert, RAR geht beim NZB-Import nicht (von Hand: apt install libarchive-tools)"
    fi
    install_rclone

    # Zeitlimits: nginx und PHP auf 300 Sekunden, sonst 502/504 bei großen Seiten
    info "Zeitlimits"
    if [[ -f "$NGINX_SITE" ]] && grep -q 'fastcgi_read_timeout' "$NGINX_SITE"; then
        local alt
        alt="$(grep -oP 'fastcgi_read_timeout\s+\K[0-9]+' "$NGINX_SITE" | head -n1)"
        if [[ -n "$alt" && "$alt" -lt 300 ]]; then
            sed -i 's/fastcgi_read_timeout[[:space:]]\+[0-9]\+;/fastcgi_read_timeout 300;/' "$NGINX_SITE"
            nginx -t >/dev/null 2>&1 && systemctl reload nginx && ok "nginx: Zeitlimit von ${alt}s auf 300s" || warn "nginx meckert, Zeitlimit nicht geändert"
        else
            ok "nginx: Zeitlimit passt"
        fi
    elif [[ -f "$NGINX_SITE" ]]; then
        warn "In $NGINX_SITE steht kein fastcgi_read_timeout. Von Hand eintragen: fastcgi_read_timeout 300;"
    fi
    tune_php

    info "Pre-Dienst"
    if [[ ! -f "$PRE_SERVICE" ]]; then
        write_pre_service "$PRE_SERVICE"
        systemctl daemon-reload
        systemctl enable --now drstr4nge-pre || warn "Pre-Dienst nicht gestartet: systemctl status drstr4nge-pre"
        ok "Pre-Dienst eingerichtet"
    else
        systemctl restart drstr4nge-pre || warn "Pre-Dienst nicht neu gestartet: systemctl status drstr4nge-pre"
        ok "Pre-Dienst neu gestartet"
    fi
    systemctl reload "php${PHP_VERSION}-fpm" 2>/dev/null || true

    # ---------- Selbsttest, SOLANGE die Rückholung noch greift ----------
    # Ohne diesen Test galt ein Update als gelungen, sobald alle Befehle ohne Fehler durchliefen.
    # Ein Programmstand, der erst beim Benutzen zerbricht (Tippfehler in einer Klasse, fehlende
    # Datei, kaputte .env), wurde dadurch NICHT zurückgeholt - die Rückholung war vorher entschärft.
    selbsttest || restore_snapshot "$SNAP"

    trap - ERR
    echo
    ok "Fertig: Version $new. Im Browser mit Strg+F5 neu laden."
    ok "Sicherung des alten Stands: $SNAP"
    ok "Zurück auf den vorherigen Stand: sudo bash zuruecksetzen.sh --letzte"
}


if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
    update_main "$@"
fi
