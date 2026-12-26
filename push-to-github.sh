#!/usr/bin/env bash
# Push the Ledger tracker to github.com/BinyamSelamu/Transaction_Tracker
#
# Needs a fine-grained token with:
#   Repository permissions -> Contents: Read and write
#   Account permissions    -> Repository creation: Read and write
# The token value does NOT change when you edit permissions in GitHub's UI,
# so the existing token keeps working.
#
# Usage:  ./push-to-github.sh

set -euo pipefail

REPO_SLUG="BinyamSelamu/Transaction_Tracker"
API="https://api.github.com"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

TOKEN="${GH_TOKEN:-}"
if [[ -z "$TOKEN" ]]; then
    TOKEN="$(sed -n 's|https://[^:]*:\(.*\)@github.com|\1|p' "$HOME/.git-credentials" 2>/dev/null | head -1)"
fi
if [[ -z "$TOKEN" ]]; then
    echo "No token found. Set GH_TOKEN or run: git credential approve" >&2
    exit 1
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
        python3 -c "import json;print(json.load(open('/tmp/create.json')).get('message','?'))" >&2
        exit 1
    fi
    echo "    Created."
fi

echo "==> Setting remote"
cd "$HERE"
git remote remove origin 2>/dev/null || true
git remote add origin "https://github.com/$REPO_SLUG.git"

echo "==> Pushing main"
git push -u origin main

echo "==> Done: https://github.com/$REPO_SLUG"
