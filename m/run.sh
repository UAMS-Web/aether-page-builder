#!/usr/bin/env bash
SK=vendor/orchestra/testbench-core/laravel/storage
DEV=/dev/$(lsblk -no PKNAME "$(findmnt -no SOURCE -T .)" | head -1)
run() {
  rm -f $SK/framework/views/*.php $SK/statamic/search/*.json; sync
  pre=(env); [ -n "$2" ] && pre=(sudo systemd-run --quiet --scope --uid=$(id -u) --gid=$(id -g) -p "IOWriteIOPSMax=$DEV $2" -E PATH=$PATH --)
  s=$(date +%s.%N)
  "${pre[@]}" vendor/bin/pest --parallel --testsuite=Unit,Integration --log-junit=/tmp/j.xml > /tmp/out.txt 2>&1
  echo "=== $1  wall $(echo "$(date +%s.%N)-$s" | bc | cut -c1-5)s  $(grep -a -o 'Tests:.*' /tmp/out.txt | sed 's/\x1b\[[0-9;]*m//g')  index files: $(ls $SK/statamic/search/*.json 2>/dev/null | wc -l) left: $(ls $SK/framework/testing 2>/dev/null | wc -l)"
  php .claude/skills/pest-testing/scripts/check-slowest-class.php --report=/tmp/j.xml --share-ceiling=25 --ceiling=900 --share-floor=10 2>&1 | head -7
}
for i in 1 2; do git checkout -q origin/main -- tests; run "before, 20 writes/s" 20; git checkout -q HEAD -- tests; run "after, 20 writes/s" 20; run "after, 8 writes/s" 8; run "after, normal disk" ""; done
