#!/usr/bin/env bash
# DrStr4nge Indexer: auf einen früheren Stand zurück (z.B. wenn eine neue Version Probleme macht).
#   sudo bash zuruecksetzen.sh                -> fragt nach der Version (Vorschlag: die vorige)
#   sudo bash zuruecksetzen.sh v1.19.0        -> genau diese Version
#   sudo bash zuruecksetzen.sh --letzte       -> zurück auf den Stand VOR dem letzten Update (empfohlen)
#   sudo bash zuruecksetzen.sh --sicherung    -> dasselbe (alter Name, bleibt gültig)
#   sudo bash zuruecksetzen.sh --sicherungen  -> vorhandene Sicherungen auflisten
# Daten, .env, Logo und Cover bleiben erhalten.
set -euo pipefail
REPO="${REPO:-https://github.com/DrStr4nge-source/drstr4nge-indexer.git}"
APP_DIR="${APP_DIR:-/var/www/indexer}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/drstr4nge}"
[[ $EUID -eq 0 ]] || { echo "Bitte mit sudo starten: sudo bash zuruecksetzen.sh" >&2; exit 1; }

# Sicherungen, die update.sh vor jedem Update anlegt
if [[ "${1:-}" == "--sicherungen" ]]; then
    ls -1dt "$BACKUP_DIR"/*/ 2>/dev/null | while read -r d; do
        printf '%s  (Version %s)%s\n' "${d%/}" "$(cat "$d/VERSION-vorher" 2>/dev/null || echo '?')" \
            "$([[ -f "$d/datenbank.sql.gz" ]] && echo ', mit Datenbank-Abzug' || echo '')"
    done
    [[ -d "$BACKUP_DIR" ]] || echo "Noch keine Sicherungen in $BACKUP_DIR."
    exit 0
fi

if [[ "${1:-}" == "--letzte" || "${1:-}" == "--sicherung" ]]; then
    snap="${2:-$(ls -1dt "$BACKUP_DIR"/*/ 2>/dev/null | head -n1)}"
    snap="${snap%/}"
    [[ -n "$snap" && -d "$snap/code" ]] || { echo "Keine Sicherung gefunden. Vorhandene: sudo bash zuruecksetzen.sh --sicherungen" >&2; exit 1; }
    # Pflicht-Dateien der Sicherung prüfen, damit nicht ein halber Stand zurückgeholt wird
    for muss in VERSION artisan; do
        [[ -e "$snap/code/$muss" ]] || { echo "Sicherung $snap ist unvollständig ($muss fehlt). Andere wählen: sudo bash zuruecksetzen.sh --sicherungen" >&2; exit 1; }
    done
    vorher="$(cat "$snap/VERSION-vorher" 2>/dev/null || echo '?')"
    jetzt="$(tr -d '[:space:]' < "$APP_DIR/VERSION" 2>/dev/null || echo '?')"
    echo "Sicherung: $snap (Version $vorher), installiert ist $jetzt."
    read -rp "Diesen Stand zurückholen? (ja/nein) [nein]: " ja
    [[ "${ja,,}" =~ ^(j|ja|y|yes)$ ]] || { echo "Abgebrochen, nichts geändert."; exit 0; }
    [[ -d "$snap/code/vendor" ]] && rm -rf "$APP_DIR/vendor"   # Pakete ganz ersetzen, nicht mischen
    cp -a "$snap/code/." "$APP_DIR/"
    rm -f "$APP_DIR/bootstrap/cache/packages.php" "$APP_DIR/bootstrap/cache/services.php"
    (cd "$APP_DIR" && php artisan config:clear >/dev/null 2>&1; php artisan view:clear >/dev/null 2>&1) || true
    chown -R www-data:www-data "$APP_DIR" 2>/dev/null || true
    systemctl reload php8.5-fpm 2>/dev/null || true
    echo "Fertig: Programmstand $vorher ist wieder da. Im Browser mit Strg+F5 neu laden."
    for abzug in "$snap/datenbank.sql.gz" "$snap/datenbank-ohne-releases.sql.gz"; do
        [[ -f "$abzug" ]] || continue
        echo "Die Datenbank wurde nicht angefasst. Falls sie auch zurück soll:"
        echo "  gunzip -c $abzug | mysql -u <benutzer> -p <datenbank>"
        [[ "$abzug" == *ohne-releases* ]] && echo "  (dieser Abzug enthält alles außer den größten Tabellen, z. B. den Releases)"
    done
    exit 0
fi
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
git clone -q "$REPO" "$tmp/dsi"
git -C "$tmp/dsi" fetch -q --tags
now="$(tr -d '[:space:]' < "$APP_DIR/VERSION" 2>/dev/null || echo '?')"
mapfile -t tags < <(git -C "$tmp/dsi" tag -l 'v*' --sort=-v:refname | head -n 8)
prev=""
for t in "${tags[@]}"; do
    if [[ "$t" != "v$now" ]] && [[ "$(printf '%s\n%s\n' "${t#v}" "$now" | sort -V | head -n1)" == "${t#v}" ]]; then prev="$t"; break; fi
done
want="${1:-}"
if [[ -z "$want" ]]; then
    echo "Installiert: $now"
    echo "Vorhandene Versionen: ${tags[*]}"
    read -rp "Zurück auf Version [${prev:-?}]: " want
    want="${want:-$prev}"
fi
[[ -n "$want" ]] || { echo "Keine Version gewählt." >&2; exit 1; }
[[ "$want" == v* ]] || want="v$want"
git -C "$tmp/dsi" rev-parse -q --verify "refs/tags/$want" >/dev/null || { echo "Version $want gibt es nicht." >&2; exit 1; }
read -rp "Wirklich von $now auf $want zurück? (ja/nein) [nein]: " ok
[[ "${ok,,}" =~ ^(j|ja|y|yes)$ ]] || { echo "Abgebrochen, nichts geändert."; exit 0; }
UPDATE_VERSION="$want" APP_DIR="$APP_DIR" bash "$tmp/dsi/update.sh"
echo "Fertig: $want ist installiert. Wieder auf die neueste Version: sudo bash update.sh (aus einem frischen Klon)."
