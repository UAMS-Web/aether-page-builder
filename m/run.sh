#!/usr/bin/env bash
SK=vendor/orchestra/testbench-core/laravel/storage
DEV=/dev/$(lsblk -no PKNAME "$(findmnt -no SOURCE -T .)" | head -1); findmnt -no FSTYPE,OPTIONS -T .
run() { # label nosearch limit
  rm -f /tmp/mlog-* $SK/framework/views/*.php $SK/statamic/search/*.json; sync
  pre=(env); [ -n "$3" ] && pre=(sudo systemd-run --quiet --scope --uid=$(id -u) --gid=$(id -g) -p "IOWriteIOPSMax=$DEV $3" -E PATH=$PATH -E NOSEARCH=$2 --)
  s=$(date +%s.%N)
  "${pre[@]}" env M_LOG=/tmp/mlog NOSEARCH=$2 vendor/bin/pest --parallel --testsuite=Unit,Integration --log-junit=/tmp/j.xml > /tmp/out.txt 2>&1
  echo "=== $1  wall $(echo "$(date +%s.%N)-$s" | bc | cut -c1-5)s  $(grep -a -o 'Tests:.*' /tmp/out.txt | sed 's/\x1b\[[0-9;]*m//g')  index files: $(ls $SK/statamic/search/*.json 2>/dev/null | wc -l)"
  python3 m/report.py /tmp/mlog | head -7
  php .claude/skills/pest-testing/scripts/check-slowest-class.php --report=/tmp/j.xml --share-ceiling=25 --ceiling=900 --share-floor=10 2>&1 | head -7
}
vendor/bin/pest --parallel --testsuite=Unit > /dev/null 2>&1
for i in 1 2 3; do run "normal disk, with index $i" "" ""; run "normal disk, no index $i" 1 ""; done
for l in 20 8; do for i in 1 2; do run "writes limited to $l/s, with index $i" "" $l; run "writes limited to $l/s, no index $i" 1 $l; done; done
