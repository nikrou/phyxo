#!/bin/sh
# Copy the dev archives of a directory to a server, update the "latest" links and remove the oldest archives.
#
# Usage: tools/publish_dev_archives.sh <directory> <rsync destination>
#   tools/publish_dev_archives.sh target user@example.org:
#
#   KEEP   number of days with archives kept on the server; 7 by default

set -eu

[ $# -eq 2 ] || { echo "Usage: $0 <directory> <rsync destination>" >&2; exit 1; }

SOURCE=$1
DESTINATION=$2
KEEP=${KEEP:-7}
DEV_ARCHIVE='^phyxo-.+-dev-[0-9]{8}\.(zip|tgz)$'
WORK_DIR=$(mktemp -d)
trap 'rm -rf "$WORK_DIR"' EXIT

mkdir "$WORK_DIR/links" "$WORK_DIR/empty"
for extension in zip tgz; do
    archive=$(ls "$SOURCE" | grep -E "$DEV_ARCHIVE" | grep "\.$extension\$" | sort | tail -n 1)
    [ -n "$archive" ] || { echo "No dev archive ($extension) in $SOURCE" >&2; exit 1; }
    rsync -pt --chmod=F644 "$SOURCE/$archive" "$DESTINATION"
    ln -s "$archive" "$WORK_DIR/links/phyxo-dev-latest.$extension"
done

# after the archives: a link never points to a file that is not there yet
rsync -rl "$WORK_DIR/links/" "$DESTINATION"

rsync --list-only "$DESTINATION" | awk '{print $NF}' | grep -E "$DEV_ARCHIVE" > "$WORK_DIR/published"
sed -E 's/.*-([0-9]{8})\.[a-z]+$/\1/' "$WORK_DIR/published" | sort -ru | tail -n "+$((KEEP + 1))" > "$WORK_DIR/old_days"

while read -r day; do
    grep -e "-$day\." "$WORK_DIR/published" | sed 's/^/+ \//' >> "$WORK_DIR/filter"
done < "$WORK_DIR/old_days"

if [ -s "$WORK_DIR/filter" ]; then
    # only the files listed in the filter are deleted, all the others are excluded
    echo '- *' >> "$WORK_DIR/filter"
    rsync -rv --delete --filter="merge $WORK_DIR/filter" "$WORK_DIR/empty/" "$DESTINATION"
fi
