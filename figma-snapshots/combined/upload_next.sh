#!/bin/sh
# usage: upload_next.sh SUBMIT_URL  -> POSTs the next not-yet-uploaded combined file, records it.
cd "$(dirname "$0")"
touch uploaded.txt
for f in dashboard-desktop.html auth-desktop.html dashboard-mobile.html auth-mobile.html; do
  grep -qx "$f" uploaded.txt && continue
  res=$(curl -sS -X POST "$1" -H "Content-Type: text/html" --data-binary @"$f") || exit 1
  echo "$f: $res"
  echo "$res" | grep -q '"success":true' && echo "$f" >> uploaded.txt
  exit 0
done
echo "ALL DONE"
