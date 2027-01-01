#!/usr/bin/env bash
sudo apt-get install -y -q strace >/dev/null 2>&1
export M_LOG=/tmp/mlog
for c in LinkFieldButtonTest BioBlockViewTest FormStaticCachingTest FieldsetsTest StackedMarkupTest LinkListSchemeTest CardImageViewTest; do
  find vendor/orchestra/testbench-core/laravel/storage/framework -type f ! -name .gitignore -delete
  strace -f -y -T -e trace=connect,sendto,recvfrom,poll,flock,fcntl,fsync,fdatasync,getrandom,nanosleep,clock_nanosleep,execve,wait4,fchmod,rename -o /tmp/s.txt php vendor/bin/pest tests/Integration/$c.php > /tmp/o.txt 2>&1
  echo "=== $c $(grep -a -o 'Tests:.*' /tmp/o.txt | sed 's/\x1b\[[0-9;]*m//g')"
  sed -E 's/^[0-9]+ +//; s/\(.*//' /tmp/s.txt | sort | uniq -c | sort -rn | head -12 | tr '\n' ';'; echo
  grep -E 'connect\(|execve\(' /tmp/s.txt | grep -v ENOENT | cut -c1-230 | sort -k2 | uniq -c -f1 | head -14
  echo '-- slowest calls'; grep -oE '^[0-9]+ .*<[0-9.]+>$' /tmp/s.txt | sed -E 's/(.*)<([0-9.]+)>$/\2 \1/' | sort -rn | head -4 | cut -c1-200
  echo '-- locked files'; grep -E 'flock\(' /tmp/s.txt | grep -oE '<[^>]+>, LOCK_[A-Z|_]+' | sed -E 's/[0-9a-f]{20,}/HASH/g' | sort | uniq -c | sort -rn | head -6
done
