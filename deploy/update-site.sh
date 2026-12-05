#!/usr/bin/env bash
set -euo pipefail
umask 022

if [[ $# != 2 || $(id -u) == 0 ]]; then
    echo 'Usage (as the deployment user): update-site.sh /path/to/clone /path/to/webroot' >&2
    exit 2
fi

repo=$(realpath -e -- "$1")
webroot=$(realpath -e -- "$2")
[[ -d "$repo" && -d "$webroot" && "$repo" != "$webroot" && "$webroot" != / ]]
[[ "$repo/" != "$webroot/"* && "$webroot/" != "$repo/"* ]]

origin=$(git -C "$repo" remote get-url origin)
case "$origin" in
    https://github.com/orohimaru2/alexsoft.git|git@github.com:orohimaru2/alexsoft.git|ssh://git@github.com/orohimaru2/alexsoft.git) ;;
    *) echo 'Unexpected Git origin.' >&2; exit 2 ;;
esac

status="$(dirname -- "$webroot")/.$(basename -- "$webroot").deployment"
exec 9>"$status.lock"
flock -n 9 || exit 75

previous=''
if [[ -f "$status" ]]; then
    previous=$(sed -n 's/^commit=\([0-9a-f]\{40\}\)$/\1/p' "$status" | head -n 1)
fi
stage=$(mktemp -d)
result=failed
write_status() {
    local code=$?
    trap - EXIT
    printf 'commit=%s\nchecked_at=%s\nresult=%s\n' "$previous" "$(date -u +%FT%TZ)" "$result" > "$stage/status"
    local status_temp
    status_temp=$(mktemp "$status.XXXXXX")
    if ! cat "$stage/status" > "$status_temp" || ! chmod 0644 "$status_temp" || ! mv -fT -- "$status_temp" "$status"; then
        rm -f -- "$status_temp"
        code=1
    fi
    rm -rf -- "$stage"
    exit "$code"
}
trap write_status EXIT
trap 'exit 124' TERM

export GIT_TERMINAL_PROMPT=0
git -C "$repo" fetch --no-tags origin refs/heads/main
commit=$(git -C "$repo" rev-parse --verify 'FETCH_HEAD^{commit}')
if [[ "$commit" == "$previous" ]]; then
    result=current
    exit 0
fi
if [[ -n "$previous" ]] && ! git -C "$repo" merge-base --is-ancestor "$previous" "$commit"; then
    echo 'Refusing to deploy a rewritten main branch.' >&2
    exit 1
fi

files=(
    index.html index.php sitemap.php rule.html privacy.html accounts.css catalog.css
    account.php admin.php admin-setup.php admin-orders.php checkout.php download.php auth.php settings.php products.php wallet.php
    api/catalog.php api/order-payment.php api/site-info.php api/product-image.php
    includes/accounts.php includes/database.php includes/checkout.php
    includes/payment-gateways.php includes/payment-settings.php
    includes/site-settings.php includes/site-seo.php includes/social-login.php
    includes/deployment.php includes/product-files.php includes/product-editor.php includes/checkout-view.php
)
mkdir "$stage/site"
git -C "$repo" archive "$commit" -- "${files[@]}" | tar -xf - -C "$stage/site"
for file in "${files[@]}"; do
    [[ -f "$stage/site/$file" && ! -L "$stage/site/$file" ]]
    if [[ "$file" == *.php ]]; then
        php -l "$stage/site/$file" >/dev/null
    fi
done

# Copy only the listed files. Domain settings, secrets, and downloads stay outside this update.
printf '%s\n' "${files[@]}" | rsync -r --delay-updates --checksum --files-from=- "$stage/site/" "$webroot/"
previous=$commit
result=updated
