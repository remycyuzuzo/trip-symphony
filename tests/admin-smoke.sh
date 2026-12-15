#!/bin/sh
set -eu

test "${TRIP_ADMIN_SMOKE:-}" = 1
base=http://127.0.0.1:8000
work=$(mktemp -d)
image=
trap 'if [ -n "$image" ]; then rm -f -- "var/uploads/images/$image"; fi; rm -f -- "$work/cookies" "$work/headers" "$work/body" "$work/not-an-image" "$work/valid-image"; rmdir "$work"' EXIT

password=$(php -r 'echo bin2hex(random_bytes(24));')
email="admin-smoke-$(php -r 'echo bin2hex(random_bytes(6));')@example.test"
printf '%s\n%s\n' "$password" "$password" | php bin/console app:admin:create "$email" 'Smoke Test' >/dev/null

expect_status() {
    expected=$1
    shift
    status=$(curl -sS --max-time 60 -b "$work/cookies" -c "$work/cookies" -D "$work/headers" -o "$work/body" -w '%{http_code}' "$@")
    if [ "$status" != "$expected" ]; then
        printf 'Expected HTTP %s, received %s\n' "$expected" "$status" >&2
        exit 1
    fi
}

csrf_token() {
    sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' "$work/body"
}

sign_in() {
    expect_status 200 "$base/admin/login"
    token=$(csrf_token)
    test -n "$token"
    expect_status 302 "$base/admin/login" --data-urlencode "_username=$email" --data-urlencode "_password=$1" --data-urlencode "_csrf_token=$token"
}

expect_status 302 "$base/admin"
grep -qi '^location: .*/admin/login' "$work/headers"
image=$(php tests/admin-image.php "$work")
expect_status 302 "$base/admin/media/$image"
expect_status 404 "$base/var/uploads/images/$image"

# Omitting the login CSRF token does not establish an admin session.
expect_status 302 "$base/admin/login" --data-urlencode "_username=$email" --data-urlencode "_password=$password"
expect_status 302 "$base/admin"

sign_in "$password"
expect_status 200 "$base/admin"
grep -Fq "$email" "$work/body"
grep -Fq 'Recent articles' "$work/body"
grep -Fq 'Create an article' "$work/body"
if grep -Fq 'Manage users' "$work/body"; then
    printf 'Regular administrators must not see the user management shortcut.\n' >&2
    exit 1
fi
logout_token=$(csrf_token)
test -n "$logout_token"
expect_status 200 "$base/admin/media/$image"
grep -qi '^content-type: image/png' "$work/headers"
grep -qi '^x-content-type-options: nosniff' "$work/headers"
grep -qi '^cache-control:.*no-store' "$work/headers"

expect_status 405 "$base/admin/logout"
expect_status 403 "$base/admin/logout" --data ''
expect_status 200 "$base/admin"
expect_status 302 "$base/admin/logout" --data-urlencode "_csrf_token=$logout_token"
expect_status 302 "$base/admin"
expect_status 302 "$base/admin/media/$image"

for attempt in 1 2 3 4 5; do
    sign_in "wrong-$attempt"
done
sign_in "$password"
expect_status 302 "$base/admin"

printf 'Admin session, CSRF, throttling and private image checks passed.\n'
