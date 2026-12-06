#!/usr/bin/env bash

# Project Backup 1.0.2
# Creates a timestamped tar.gz archive, SHA256 checksum and backup manifest.
# Usage: ./backup.sh [project_directory] [backup_root]

set -Eeuo pipefail

SCRIPT_NAME="Project Backup"
SCRIPT_VERSION="1.0.2"
DEFAULT_BACKUP_ROOT="/var/www/backups"

usage() {
    cat <<USAGE
${SCRIPT_NAME} ${SCRIPT_VERSION}

Usage:
  ./backup.sh [project_directory] [backup_root]

Examples:
  ./backup.sh
  ./backup.sh /var/www/projects/genie-image
  ./backup.sh /var/www/projects/genie-image /mnt/backups

When arguments are omitted, the current directory is backed up to:
  ${DEFAULT_BACKUP_ROOT}/<project-name>/

Excluded from the archive:
  vendor/
  .phpunit.cache/

The .git directory and project documentation are included.
USAGE
}

fail() {
    printf 'ERROR: %s\n' "$*" >&2
    exit 1
}

# Read interactive input with Bash Readline so Backspace, Delete, and cursor
# editing work correctly even when the user changes keyboard layouts.
# For piped/non-interactive input, use the regular read builtin.
read_prompt() {
    local prompt="$1"
    local variable_name="$2"

    if [[ -t 0 ]]; then
        IFS= read -e -r -p "$prompt" "$variable_name"
    else
        IFS= read -r -p "$prompt" "$variable_name"
    fi
}

# Shared confirmation convention used by both Project Backup and Project Restore.
# Only an affirmative answer proceeds; empty input and all other answers mean No.
confirm() {
    local prompt="$1"
    local answer=""

    read_prompt "${prompt} [y/N] " answer || answer=""
    answer="${answer//$'\r'/}"
    answer="${answer#"${answer%%[![:space:]]*}"}"
    answer="${answer%"${answer##*[![:space:]]}"}"
    answer="${answer,,}"

    case "$answer" in
        y|yes|у|так|т) return 0 ;;
        *) return 1 ;;
    esac
}

on_error() {
    local exit_code=$?
    printf '\nERROR: backup failed near line %s (exit code %s).\n' "${BASH_LINENO[0]:-unknown}" "$exit_code" >&2
    exit "$exit_code"
}

trap on_error ERR

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
    usage
    exit 0
fi

PROJECT_INPUT="${1:-$PWD}"
BACKUP_ROOT_INPUT="${2:-$DEFAULT_BACKUP_ROOT}"

for command_name in realpath tar sha256sum date mktemp mv mkdir rm stat du awk tr wc; do
    command -v "$command_name" >/dev/null 2>&1 || fail "Required command not found: $command_name"
done

[[ -d "$PROJECT_INPUT" ]] || fail "Project directory does not exist: $PROJECT_INPUT"
PROJECT_DIR="$(realpath -e -- "$PROJECT_INPUT")"
[[ -d "$PROJECT_DIR" ]] || fail "Project path is not a directory: $PROJECT_DIR"

PROJECT_NAME="$(basename -- "$PROJECT_DIR")"
[[ -n "$PROJECT_NAME" && "$PROJECT_NAME" != "/" ]] || fail "Could not determine project name."
PROJECT_PARENT="$(dirname -- "$PROJECT_DIR")"

# Resolve the intended destination even when the backup root does not exist yet.
BACKUP_DIR="$(realpath -m -- "$BACKUP_ROOT_INPUT/$PROJECT_NAME")"

# Prevent the archive from being created inside the directory being archived.
case "$BACKUP_DIR/" in
    "$PROJECT_DIR/"*)
        fail "Backup destination is inside the project directory. Choose a location outside the project."
        ;;
esac

GIT_STATE="No Git repository detected"
GIT_COMMIT="N/A"
if git -C "$PROJECT_DIR" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    GIT_COMMIT="$(git -C "$PROJECT_DIR" rev-parse --short HEAD 2>/dev/null || printf 'No commit yet')"
    if [[ -z "$(git -C "$PROJECT_DIR" status --porcelain --untracked-files=all 2>/dev/null)" ]]; then
        GIT_STATE="Clean working tree"
    else
        GIT_STATE="Working tree has uncommitted changes (these files are included if not excluded)"
    fi
fi

STAMP="$(date +%Y%m%d-%H%M%S)"
ARCHIVE_NAME="${PROJECT_NAME}-${STAMP}.tar.gz"
ARCHIVE="${BACKUP_DIR}/${ARCHIVE_NAME}"

# Avoid overwriting a backup created in the same second.
if [[ -e "$ARCHIVE" ]]; then
    suffix=1
    while [[ -e "${BACKUP_DIR}/${PROJECT_NAME}-${STAMP}-${suffix}.tar.gz" ]]; do
        ((suffix += 1))
    done
    ARCHIVE_NAME="${PROJECT_NAME}-${STAMP}-${suffix}.tar.gz"
    ARCHIVE="${BACKUP_DIR}/${ARCHIVE_NAME}"
fi

CHECKSUM="${ARCHIVE}.sha256"
MANIFEST="${ARCHIVE%.tar.gz}.manifest.txt"

printf '\n%s %s\n' "$SCRIPT_NAME" "$SCRIPT_VERSION"
printf '%s\n' '------------------------------------------------------------'
printf 'Project:          %s\n' "$PROJECT_NAME"
printf 'Source:           %s\n' "$PROJECT_DIR"
printf 'Destination:      %s\n' "$BACKUP_DIR"
printf 'Archive:          %s\n' "$ARCHIVE_NAME"
printf 'Git commit:       %s\n' "$GIT_COMMIT"
printf 'Git state:        %s\n' "$GIT_STATE"
printf 'Excluded:         vendor/, .phpunit.cache/\n'
printf 'Included:         All other project files, including hidden files and .git/ if present\n'
printf '%s\n' 'Database:         Not included (files-only backup)'
printf '%s\n' '------------------------------------------------------------'

if ! confirm "Create this backup?"; then
    printf 'Cancelled. No archive was created.\n'
    exit 0
fi

mkdir -p -- "$BACKUP_DIR"
[[ -w "$BACKUP_DIR" ]] || fail "Backup directory is not writable: $BACKUP_DIR"

TMP_ARCHIVE="$(mktemp "${BACKUP_DIR}/.backup-${PROJECT_NAME}.XXXXXX.tar.gz")"
cleanup() {
    if [[ -n "${TMP_ARCHIVE:-}" && -f "$TMP_ARCHIVE" ]]; then
        rm -f -- "$TMP_ARCHIVE"
    fi
}
trap cleanup EXIT

printf '\n[1/4] Creating archive...\n'
tar -czf "$TMP_ARCHIVE" \
    --exclude="${PROJECT_NAME}/vendor" \
    --exclude="${PROJECT_NAME}/.phpunit.cache" \
    -C "$PROJECT_PARENT" \
    -- "$PROJECT_NAME"

printf '[2/4] Verifying archive structure...\n'
tar -tzf "$TMP_ARCHIVE" >/dev/null

mv -- "$TMP_ARCHIVE" "$ARCHIVE"
TMP_ARCHIVE=""

printf '[3/4] Creating and verifying SHA256 checksum...\n'
(
    cd -- "$BACKUP_DIR"
    sha256sum -- "$ARCHIVE_NAME" > "${ARCHIVE_NAME}.sha256"
    sha256sum --check "${ARCHIVE_NAME}.sha256"
)

HASH="$(sha256sum -- "$ARCHIVE" | awk '{print $1}')"
FILE_COUNT="$(tar -tzf "$ARCHIVE" | wc -l | tr -d '[:space:]')"

printf '[4/4] Writing backup manifest...\n'
{
    printf '%s\n' "${SCRIPT_NAME} ${SCRIPT_VERSION}"
    printf 'Created:          %s\n' "$(date --iso-8601=seconds)"
    printf 'Project:          %s\n' "$PROJECT_NAME"
    printf 'Source:           %s\n' "$PROJECT_DIR"
    printf 'Archive:          %s\n' "$ARCHIVE_NAME"
    printf 'Archive size:     %s bytes\n' "$(stat -c '%s' -- "$ARCHIVE")"
    printf 'Files in archive: %s\n' "$FILE_COUNT"
    printf 'SHA256:           %s\n' "$HASH"
    printf 'Git commit:       %s\n' "$GIT_COMMIT"
    printf 'Git state:        %s\n' "$GIT_STATE"
    printf 'Excluded:         vendor/, .phpunit.cache/\n'
    printf 'Database:         Not included (files-only backup)\n'
} > "$MANIFEST"

printf '\n%s\n' '============================================================'
printf 'BACKUP COMPLETED: %s\n' "$PROJECT_NAME"
printf 'Archive:  %s\n' "$ARCHIVE"
printf 'Checksum: %s\n' "$CHECKSUM"
printf 'Manifest: %s\n' "$MANIFEST"
printf 'Size:     %s\n' "$(du -h -- "$ARCHIVE" | awk '{print $1}')"
printf 'SHA256:   %s\n' "$HASH"
printf 'Files:    %s\n' "$FILE_COUNT"
printf '%s\n' 'Archive and checksum verification: OK'
printf '%s\n' '============================================================'
