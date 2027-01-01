#!/usr/bin/env bash
run() { # label, xml, prefix...
  label=$1; xml=$2; shift 2
  rm -f /tmp/mlog-* ; rm -rf vendor/orchestra/testbench-core/laravel/storage/framework/views/*.php
  sync; [ "${COLD:-0}" = 1 ] && echo 3 | sudo tee /proc/sys/vm/drop_caches >/dev/null
  s=$(date +%s.%N)
  M_LOG=/tmp/mlog "$@" vendor/bin/pest --parallel --testsuite=Unit,Integration -c $xml --log-junit=/tmp/j.xml > /tmp/out.txt 2>&1
  echo "=== $label  wall $(echo "$(date +%s.%N)-$s" | bc | cut -c1-5)s  $(grep -a -o 'Tests:.*' /tmp/out.txt | sed 's/\x1b\[[0-9;]*m//g')"
  python3 m/report.py /tmp/mlog
  php .claude/skills/pest-testing/scripts/check-slowest-class.php --report=/tmp/j.xml --share-ceiling=25 --ceiling=900 --share-floor=10 2>&1 | head -5
}
sed 's#vendor/autoload.php#tests/bootstrap-warm.php#' phpunit.xml > phpunit-warm.xml
DEV=$(lsblk -no PKNAME "$(findmnt -no SOURCE -T .)" | head -1); DEV=/dev/${DEV:-sda}; echo "device $DEV"
slow="sudo systemd-run --quiet --scope --uid=$(id -u) --gid=$(id -g) -p IOReadIOPSMax='$DEV 400' -E M_LOG=/tmp/mlog -E PATH=$PATH --"
COLD=0 run "as is, warm disk" phpunit.xml env
for i in 1 2; do COLD=1 run "as is, cold $i" phpunit.xml env; COLD=1 run "warm-up, cold $i" phpunit-warm.xml env; done
for i in 1 2; do COLD=1 eval run '"as is, cold and throttled '$i'"' phpunit.xml $slow; COLD=1 eval run '"warm-up, cold and throttled '$i'"' phpunit-warm.xml $slow; done
