#!/usr/bin/env bash

# Project Restore 1.2.4
# Lists project backups and offers isolated test restore or full in-place restore.
# Full restore moves the current project aside first and rolls it back if replacement fails.
# Usage: ./restore.sh [backup_directory]

set -Eeuo pipefail

SCRIPT_NAME="Project Restore"
SCRIPT_VERSION="1.2.4"
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
PROJECT_NAME="$(basename -- "$SCRIPT_DIR")"
DEFAULT_BACKUP_DIR="/var/www/backups/${PROJECT_NAME}"

usage() {
    cat <<USAGE
${SCRIPT_NAME} ${SCRIPT_VERSION}

Usage:
  ./restore.sh [backup_directory]

Examples:
  ./restore.sh
  ./restore.sh /var/www/backups/genie-image

When the argument is omitted:
  Backup directory: ${DEFAULT_BACKUP_DIR}

The script lists available <project-name>-*.tar.gz archives and lets you choose:
  1. Test restore: extract into a new directory beside the selected archive.
     The directory is named after the archive without the .tar.gz extension.
  2. Full restore: replace this project directory after moving the current
     directory aside as a rollback copy.

SHA256 sidecar files are verified when present. Older archives without a
checksum can be used only after an explicit warning confirmation.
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

TMP_DIR=""
LIST_FILE=""
TARGET_DIR=""
ROLLBACK_DIR=""
TARGET_MOVED=0

cleanup() {
    if [[ -n "$TMP_DIR" && -d "$TMP_DIR" ]]; then
        rm -rf -- "$TMP_DIR"
    fi
    if [[ -n "$LIST_FILE" && -f "$LIST_FILE" ]]; then
        rm -f -- "$LIST_FILE"
    fi
}

rollback_if_needed() {
    if (( TARGET_MOVED == 1 )) && [[ -n "$ROLLBACK_DIR" && -d "$ROLLBACK_DIR" ]] && [[ ! -e "$TARGET_DIR" ]]; then
        printf '\nWARNING: Replacement did not complete. Restoring the previous project directory...\n' >&2
        if mv -- "$ROLLBACK_DIR" "$TARGET_DIR"; then
            printf 'Previous project directory restored: %s\n' "$TARGET_DIR" >&2
            TARGET_MOVED=0
        else
            printf 'CRITICAL: Automatic rollback failed. Previous project remains at: %s\n' "$ROLLBACK_DIR" >&2
        fi
    fi
}

on_error() {
    local exit_code=$?
    trap - ERR
    printf '\nERROR: restore failed near line %s (exit code %s).\n' "${BASH_LINENO[0]:-unknown}" "$exit_code" >&2
    rollback_if_needed
    exit "$exit_code"
}

on_signal() {
    local signal_name="$1"
    local exit_code="$2"
    trap - INT TERM
    printf '\nRestore interrupted by %s.\n' "$signal_name" >&2
    rollback_if_needed
    exit "$exit_code"
}

trap on_error ERR
trap cleanup EXIT
trap 'on_signal INT 130' INT
trap 'on_signal TERM 143' TERM

if [[ "${1:-}" == "-h" || "${1:-}" == "--help" ]]; then
    usage
    exit 0
fi

[[ $# -le 1 ]] || fail "Usage: ./restore.sh [backup_directory]"
BACKUP_DIR_INPUT="${1:-$DEFAULT_BACKUP_DIR}"

for command_name in realpath find sort cut stat du tar sha256sum awk date mktemp mkdir mv rm rmdir; do
    command -v "$command_name" >/dev/null 2>&1 || fail "Required command not found: $command_name"
done

[[ -d "$BACKUP_DIR_INPUT" ]] || fail "Backup directory does not exist: $BACKUP_DIR_INPUT"
BACKUP_DIR="$(realpath -e -- "$BACKUP_DIR_INPUT")"
BACKUP_PROJECT_NAME="$(basename -- "$BACKUP_DIR")"
[[ -n "$BACKUP_PROJECT_NAME" && "$BACKUP_PROJECT_NAME" != "/" ]] || fail "Could not determine project name from backup directory."
[[ "$BACKUP_PROJECT_NAME" == "$PROJECT_NAME" ]] || fail "Backup directory belongs to '${BACKUP_PROJECT_NAME}', but this script is in '${PROJECT_NAME}'. Run the matching project's restore.sh or pass its script directory."

TARGET_DIR="$SCRIPT_DIR"
TARGET_PARENT="$(dirname -- "$TARGET_DIR")"

printf '\n%s %s\n' "$SCRIPT_NAME" "$SCRIPT_VERSION"
printf '%s\n' '------------------------------------------------------------'
printf 'Project:          %s\n' "$PROJECT_NAME"
printf 'Backup directory: %s\n' "$BACKUP_DIR"
printf 'Test restore:     Beside selected archive\n'
printf 'Full restore to:  %s\n' "$TARGET_DIR"
printf '%s\n' '------------------------------------------------------------'

mapfile -t ARCHIVE_NAMES < <(
    find "$BACKUP_DIR" -maxdepth 1 -type f -name "${PROJECT_NAME}-*.tar.gz" -printf '%T@\t%f\n' \
        | sort -nr \
        | cut -f2-
)

((${#ARCHIVE_NAMES[@]} > 0)) || fail "No ${PROJECT_NAME}-*.tar.gz archives found in: $BACKUP_DIR"

printf '\nAvailable backups (newest first):\n\n'
for index in "${!ARCHIVE_NAMES[@]}"; do
    archive_name="${ARCHIVE_NAMES[$index]}"
    archive_path="$BACKUP_DIR/$archive_name"
    archive_size="$(du -h -- "$archive_path" | awk '{print $1}')"
    archive_date="$(stat -c '%y' -- "$archive_path" | cut -d'.' -f1)"
    checksum_status="missing"
    manifest_status="missing"
    [[ -f "${archive_path}.sha256" ]] && checksum_status="present"
    [[ -f "${archive_path%.tar.gz}.manifest.txt" ]] && manifest_status="present"

    printf ' %2d) %s\n' "$((index + 1))" "$archive_name"
    printf '     Size: %-8s Date: %s\n' "$archive_size" "$archive_date"
    printf '     SHA256: %-7s Manifest: %s\n' "$checksum_status" "$manifest_status"
done

printf '\n'
read_prompt "Choose backup number (1-${#ARCHIVE_NAMES[@]}) or q to cancel: " selection || selection=""
selection="${selection//$'\r'/}"
selection="${selection#"${selection%%[![:space:]]*}"}"
selection="${selection%"${selection##*[![:space:]]}"}"
[[ "${selection,,}" != "q" ]] || { printf 'Cancelled. Nothing was restored.\n'; exit 0; }
[[ "$selection" =~ ^[0-9]+$ ]] || fail "Selection must be a number."
((selection >= 1 && selection <= ${#ARCHIVE_NAMES[@]})) || fail "Selection is outside the available range."

ARCHIVE_NAME="${ARCHIVE_NAMES[$((selection - 1))]}"
ARCHIVE="$BACKUP_DIR/$ARCHIVE_NAME"
CHECKSUM_FILE="${ARCHIVE}.sha256"
MANIFEST_FILE="${ARCHIVE%.tar.gz}.manifest.txt"

printf '\nSelected archive: %s\n' "$ARCHIVE_NAME"

if [[ -f "$CHECKSUM_FILE" ]]; then
    printf '[1/5] Verifying SHA256 checksum...\n'
    EXPECTED_HASH="$(awk 'NR == 1 {print $1; exit}' "$CHECKSUM_FILE")"
    [[ "$EXPECTED_HASH" =~ ^[[:xdigit:]]{64}$ ]] || fail "Invalid SHA256 file: $CHECKSUM_FILE"
    ACTUAL_HASH="$(sha256sum -- "$ARCHIVE" | awk '{print $1}')"
    [[ "${EXPECTED_HASH,,}" == "${ACTUAL_HASH,,}" ]] || fail "SHA256 mismatch. The archive may be damaged or modified."
    CHECKSUM_RESULT="Verified: ${ACTUAL_HASH}"
else
    CHECKSUM_RESULT="NOT AVAILABLE — archive has no .sha256 sidecar"
    printf '\nWARNING: This archive has no SHA256 file.\n'
    printf 'The archive structure can be checked, but its original checksum cannot be verified.\n'
    if ! confirm "Continue without SHA256 verification?"; then
        printf 'Cancelled. Nothing was restored.\n'
        exit 0
    fi
fi

printf '[2/5] Checking archive integrity and paths...\n'
LIST_FILE="$(mktemp "${TMPDIR:-/tmp}/project-restore-list.XXXXXX")"
tar -tzf "$ARCHIVE" > "$LIST_FILE"
[[ -s "$LIST_FILE" ]] || fail "The selected archive is empty."

while IFS= read -r member || [[ -n "$member" ]]; do
    [[ -n "$member" ]] || continue
    case "$member" in
        /*) fail "Unsafe absolute path found in archive: $member" ;;
    esac
    case "$member" in
        "$PROJECT_NAME"|"$PROJECT_NAME/"*) ;;
        *) fail "Unexpected top-level path in archive: $member" ;;
    esac
    case "/$member/" in
        */../*) fail "Unsafe parent-directory path found in archive: $member" ;;
    esac
done < "$LIST_FILE"

printf '[3/5] Select restore mode:\n'
printf '  1) Test restore — extract beside the archive; current project is untouched.\n'
printf '  2) Full restore — replace this project directory; current directory is kept as rollback copy.\n'
read_prompt "Choose mode (1/2) or q to cancel: " mode || mode=""
mode="${mode//$'\r'/}"
mode="${mode#"${mode%%[![:space:]]*}"}"
mode="${mode%"${mode##*[![:space:]]}"}"
[[ "${mode,,}" != "q" ]] || { printf 'Cancelled. Nothing was restored.\n'; exit 0; }
case "$mode" in
    1) RESTORE_MODE="test" ;;
    2) RESTORE_MODE="full" ;;
    *) fail "Choose 1 (test), 2 (full), or q (cancel)." ;;
esac

STAMP="$(date +%Y%m%d-%H%M%S)"
MANIFEST_STATUS="not present"
[[ -f "$MANIFEST_FILE" ]] && MANIFEST_STATUS="present"

if [[ "$RESTORE_MODE" == "test" ]]; then
    DESTINATION="$BACKUP_DIR/${ARCHIVE_NAME%.tar.gz}"
    [[ ! -e "$DESTINATION" ]] || fail "Test restore destination already exists: $DESTINATION. Move or remove it before restoring this archive again."
    [[ -w "$BACKUP_DIR" ]] || fail "Backup directory is not writable, so a test restore cannot be created beside the archive: $BACKUP_DIR"

    printf '[4/5] Preparing test restore...\n'
    printf '%s\n' '------------------------------------------------------------'
    printf 'Mode:              TEST RESTORE\n'
    printf 'Project:           %s\n' "$PROJECT_NAME"
    printf 'Archive:           %s\n' "$ARCHIVE_NAME"
    printf 'Checksum:          %s\n' "$CHECKSUM_RESULT"
    printf 'Manifest:          %s\n' "$MANIFEST_STATUS"
    printf 'Destination:       %s\n' "$DESTINATION"
    printf 'Extracted layout:  Project files will be directly inside this directory\n'
    printf 'Current project:   Will not be changed\n'
    printf '%s\n' '------------------------------------------------------------'
    if ! confirm "Proceed with test restore?"; then
        printf 'Cancelled. Nothing was restored.\n'
        exit 0
    fi

    TMP_DIR="$(mktemp -d "$BACKUP_DIR/.restore-${PROJECT_NAME}.XXXXXX")"
    tar -xzf "$ARCHIVE" --no-same-owner -C "$TMP_DIR"
    [[ -d "$TMP_DIR/$PROJECT_NAME" && ! -L "$TMP_DIR/$PROJECT_NAME" ]] || fail "Expected project directory was not found after extraction."
    mv -- "$TMP_DIR/$PROJECT_NAME" "$DESTINATION"
    rmdir -- "$TMP_DIR"
    TMP_DIR=""
    FINAL_PATH="$DESTINATION"
else
    [[ -d "$TARGET_DIR" && ! -L "$TARGET_DIR" ]] || fail "Current project directory is missing or is not a normal directory: $TARGET_DIR"
    [[ -w "$TARGET_PARENT" ]] || fail "Project parent directory is not writable: $TARGET_PARENT"
    ROLLBACK_DIR="${TARGET_DIR}.before-restore-${STAMP}"
    suffix=1
    while [[ -e "$ROLLBACK_DIR" ]]; do
        ROLLBACK_DIR="${TARGET_DIR}.before-restore-${STAMP}-${suffix}"
        ((suffix += 1))
    done
    printf '[4/5] Preparing full restore...\n'
    printf '%s\n' '------------------------------------------------------------'
    printf 'Mode:              FULL RESTORE\n'
    printf 'Project:           %s\n' "$PROJECT_NAME"
    printf 'Archive:           %s\n' "$ARCHIVE_NAME"
    printf 'Checksum:          %s\n' "$CHECKSUM_RESULT"
    printf 'Manifest:          %s\n' "$MANIFEST_STATUS"
    printf 'Target:            %s\n' "$TARGET_DIR"
    printf 'Rollback copy:     %s\n' "$ROLLBACK_DIR"
    printf '%s\n' 'The current project will be renamed first, not deleted.'
    printf '%s\n' 'If installing the restored project fails, the script will try to put the current project back.'
    printf '%s\n' '------------------------------------------------------------'
    if ! confirm "Proceed with FULL restore? The current project will be kept as a rollback copy."; then
        printf 'Cancelled. Current project was not changed.\n'
        exit 0
    fi

    TMP_DIR="$(mktemp -d "${TARGET_PARENT}/.${PROJECT_NAME}.restore-stage.XXXXXX")"
    printf '[5/5] Extracting and validating archive before replacing the current project...\n'
    tar -xzf "$ARCHIVE" --no-same-owner -C "$TMP_DIR"
    [[ -d "$TMP_DIR/$PROJECT_NAME" && ! -L "$TMP_DIR/$PROJECT_NAME" ]] || fail "Expected project directory was not found after extraction."

    # Keep the previous project as a sibling directory so the rename is on the same filesystem.
    mv -- "$TARGET_DIR" "$ROLLBACK_DIR"
    TARGET_MOVED=1
    if ! mv -- "$TMP_DIR/$PROJECT_NAME" "$TARGET_DIR"; then
        rollback_if_needed
        fail "Could not place restored project at: $TARGET_DIR"
    fi
    TARGET_MOVED=0
    rmdir -- "$TMP_DIR"
    TMP_DIR=""
    FINAL_PATH="$TARGET_DIR"
fi

RESTORED_GIT_INFO="No Git repository detected"
if command -v git >/dev/null 2>&1 && git -C "$FINAL_PATH" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
    restored_commit="$(git -C "$FINAL_PATH" rev-parse --short HEAD 2>/dev/null || printf 'No commit')"
    if [[ -z "$(git -C "$FINAL_PATH" status --porcelain --untracked-files=all 2>/dev/null)" ]]; then
        restored_git_state="Clean working tree"
    else
        restored_git_state="Working tree contains uncommitted or untracked files"
    fi
    RESTORED_GIT_INFO="${restored_commit} (${restored_git_state})"
fi

printf '\n%s\n' '============================================================'
if [[ "$RESTORE_MODE" == "test" ]]; then
    printf 'TEST RESTORE COMPLETED: %s\n' "$PROJECT_NAME"
    printf 'Restored to: %s\n' "$FINAL_PATH"
    printf 'Current project: unchanged\n'
else
    printf 'FULL RESTORE COMPLETED: %s\n' "$PROJECT_NAME"
    printf 'Restored to:       %s\n' "$FINAL_PATH"
    printf 'Previous project:  %s\n' "$ROLLBACK_DIR"
    printf 'Rollback copy was retained. Delete it manually only after checking the restored project.\n'
    printf 'After this script exits, run: cd %q\n' "$TARGET_DIR"
    printf '%s\n' 'Your terminal may still be attached to the renamed rollback directory.'
fi
printf 'SHA256:            %s\n' "$CHECKSUM_RESULT"
printf 'Git:               %s\n' "$RESTORED_GIT_INFO"
printf '%s\n' 'Note: vendor/ and .phpunit.cache/ are excluded from Project Backup. Run composer install if dependencies are needed.'
printf '%s\n' '============================================================'
