#!/usr/bin/env bash
# Push the Ledger tracker to github.com/BinyamSelamu/Transaction_Tracker
#
# Token sources (first match wins):
#   $GH_TOKEN
#   /home/user/.gh-device-token      (OAuth device-flow token)
#   ~/.git-credentials
#
set -euo pipefail

REPO_SLUG="BinyamSelamu/Transaction_Tracker"
API="https://api.github.com"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

TOKEN=""
for src in "${GH_TOKEN:-}" /home/user/.gh-device-token; do
    if [[ -n "$src" ]] && [[ -f "$src" ]]; then TOKEN="$(cat "$src")"; break; fi
done
if [[ -z "$TOKEN" ]]; then
    TOKEN="$(sed -n 's|https://[^:]*:\(.*\)@github.com|\1|p' "$HOME/.git-credentials" 2>/dev/null | head -1)"
fi
if [[ -z "$TOKEN" ]]; then
    echo "No token found." >&2; exit 1
fi

auth=(-H "Authorization: Bearer $TOKEN" -H "Accept: application/vnd.github+json" -H "Content-Type: application/json")

echo "==> Checking whether $REPO_SLUG exists"
code=$(curl -sS -m 30 -o /tmp/repo.json -w '%{http_code}' "${auth[@]}" "$API/repos/$REPO_SLUG")
if [[ "$code" == "200" ]]; then
    echo "    Repository exists."
else
    echo "    Not found (HTTP $code) — creating it."
    create=$(curl -sS -m 40 -o /tmp/create.json -w '%{http_code}' -X POST "${auth[@]}" \
        "$API/user/repos" -d '{
            "name": "Transaction_Tracker",
            "description": "Personal CBE & Telebirr transaction tracker — money in, money out and net balance per period. Manual entry, SMS parsing and on-device OCR.",
            "private": false,
            "auto_init": false,
            "has_issues": true,
            "has_wiki": false
        }')
    if [[ "$create" != "201" ]]; then
        echo "    FAILED (HTTP $create):" >&2
        python3 -c "import json;d=json.load(open('/tmp/create.json'));print(d.get('message','?'),d.get('documentation_url',''))" >&2
        exit 1
    fi
    echo "    Created."
fi

echo "==> Setting remote"
cd "$HERE"
git remote remove origin 2>/dev/null || true
git remote add origin "https://github.com/$REPO_SLUG.git"

# Store credentials for the remote so plain `git push` works too.
git config credential.helper store
printf 'https://BinyamSelamu:%s@github.com\n' "$TOKEN" > "$HOME/.git-credentials"
chmod 600 "$HOME/.git-credentials"

echo "==> Pushing main"
git push -u origin main

echo "==> Verifying"
curl -sS -m 30 "${auth[@]}" "$API/repos/$REPO_SLUG" \
  | python3 -c "import json,sys;d=json.load(sys.stdin);print('    '+d['full_name']+'  '+d['html_url'])"

echo "==> Done: https://github.com/$REPO_SLUG"
