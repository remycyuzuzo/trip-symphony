#!/bin/sh
set -eu

test "${TRIP_ADMIN_SMOKE:-}" = 1
base=http://127.0.0.1:8000
work=$(mktemp -d)
trap 'rm -f -- "$work/root" "$work/user" "$work/replay" "$work/body" "$work/headers"; rmdir "$work"' EXIT

request() {
    expected=$1 cookie=$2 path=$3
    shift 3
    actual=$(curl -sS --max-time 60 -b "$work/$cookie" -c "$work/$cookie" -D "$work/headers" -o "$work/body" -w '%{http_code}' "$base$path" "$@")
    if [ "$actual" != "$expected" ]; then
        printf '%s expected %s, got %s\n' "$path" "$expected" "$actual" >&2
        exit 1
    fi
}

token() {
    sed -n "s/.*name=\"$1\"[^>]*value=\"\([^\"]*\)\".*/\1/p" "$work/body" | head -n 1
}

form_token() {
    token 'form\[_token\]'
}

login() {
    request 200 "$1" /admin/login
    csrf=$(token _csrf_token)
    request 302 "$1" /admin/login --data-urlencode "_username=$2" --data-urlencode "_password=$3" --data-urlencode "_csrf_token=$csrf"
}

action() {
    request 200 root "/admin/users/$id"
    action_token=$(awk -v action="action=\"/admin/users/$id/$1\"" 'index($0,action) {getline; split($0,p,"value=\""); split(p[2],v,"\""); print v[1]}' "$work/body")
    test -n "$action_token"
    request 303 root "/admin/users/$id/$1" --data-urlencode "_token=$action_token"
}

suffix=$(php -r 'echo bin2hex(random_bytes(6));')
root="root-$suffix@example.test"
user="user-$suffix@example.test"
root_password="Root account $suffix"
temporary="Temporary pass $suffix"
permanent="Permanent pass $suffix"
replacement="Replacement pass $suffix"
printf '%s\n%s\n' "$root_password" "$root_password" | php bin/console app:admin:create --super-admin "$root" 'Smoke Super Admin' >/dev/null

login root "$root" "$root_password"
request 200 root /admin
grep -Fq 'Manage users' "$work/body"
request 200 root /admin/users/new
csrf=$(form_token)
test -n "$csrf"
request 303 root /admin/users/new --data-urlencode "form[_token]=$csrf" --data-urlencode "form[email]=$user" \
    --data-urlencode 'form[name]=Smoke Regular' --data-urlencode 'form[temporary]=1' \
    --data-urlencode "form[password][first]=$temporary" --data-urlencode "form[password][second]=$temporary"
request 200 root /admin/users
id=$(sed -n 's|.*href="/admin/users/\([0-9][0-9]*\)" aria-label="Manage Smoke Regular".*|\1|p' "$work/body")
test -n "$id"

# Missing CSRF does not change credentials or revoke sessions.
request 403 root "/admin/users/$id/disable" --data ''
login user "$user" "$temporary"
request 302 user /admin
grep -qi '^location: .*/admin/account/password' "$work/headers"
request 403 user /admin/articles
request 403 user /admin/users
login replay "$user" "$temporary"
request 302 replay /admin/account/password
grep -qi '^location: .*/admin/login' "$work/headers"
request 200 user /admin/account/password
csrf=$(form_token)
request 303 user /admin/account/password --data-urlencode "form[_token]=$csrf" \
    --data-urlencode "form[password][first]=$permanent" --data-urlencode "form[password][second]=$permanent"
request 302 user /admin
grep -qi '^location: .*/admin/login' "$work/headers"

login user "$user" "$permanent"
request 403 user /admin/users
request 200 user /admin/account
csrf=$(form_token)
request 303 user /admin/account --data-urlencode "form[_token]=$csrf" --data-urlencode 'form[name]=Updated Smoke Name'
request 200 user /admin
grep -Fq 'Updated Smoke Name' "$work/body"

login replay "$user" "$permanent"
request 200 replay /admin
request 200 user /admin/account/password
csrf=$(form_token)
request 303 user /admin/account/password --data-urlencode "form[_token]=$csrf" \
    --data-urlencode "form[current]=$permanent" --data-urlencode "form[password][first]=$replacement" --data-urlencode "form[password][second]=$replacement"
request 302 user /admin
request 302 replay /admin

login user "$user" "$replacement"
request 200 user /admin
action revoke
request 302 user /admin
login user "$user" "$replacement"
request 200 user /admin
action promote
request 302 user /admin
login user "$user" "$replacement"
request 200 user /admin/users
action demote
request 302 user /admin
action disable
login user "$user" "$replacement"
request 302 user /admin
action enable
login user "$user" "$replacement"
request 200 user /admin

request 200 root "/admin/users/$id"
csrf=$(form_token)
request 303 root "/admin/users/$id" --data-urlencode "form[_token]=$csrf" \
    --data-urlencode "form[password][first]=$permanent" --data-urlencode "form[password][second]=$permanent"
request 302 user /admin
login user "$user" "$permanent"
request 200 user /admin
request 403 user /admin/users/new

request 200 root /admin/account
csrf=$(form_token)
request 303 root /admin/account --data-urlencode "form[_token]=$csrf" --data-urlencode 'form[name]=Updated Super Admin'
request 200 root /admin
grep -Fq 'Updated Super Admin' "$work/body"
request 200 root /admin/account/password
csrf=$(form_token)
request 303 root /admin/account/password --data-urlencode "form[_token]=$csrf" \
    --data-urlencode "form[current]=$root_password" --data-urlencode "form[password][first]=$replacement" --data-urlencode "form[password][second]=$replacement"
request 302 root /admin
login root "$root" "$replacement"
request 200 root /admin/users

request 200 user /admin/account/password
csrf=$(form_token)
for attempt in 1 2 3 4 5; do
    request 422 user /admin/account/password --data-urlencode "form[_token]=$csrf" \
        --data-urlencode "form[current]=wrong-$attempt" --data-urlencode "form[password][first]=$replacement" --data-urlencode "form[password][second]=$replacement"
    grep -Fq 'The current password is incorrect.' "$work/body"
done
request 429 user /admin/account/password --data-urlencode "form[_token]=$csrf" \
    --data-urlencode "form[current]=$permanent" --data-urlencode "form[password][first]=$replacement" --data-urlencode "form[password][second]=$replacement"
grep -qi '^retry-after:' "$work/headers"

request 200 root "/admin/users/$id"
csrf=$(form_token)
request 303 root "/admin/users/$id" --data-urlencode "form[_token]=$csrf" --data-urlencode 'form[temporary]=1' \
    --data-urlencode "form[password][first]=$temporary" --data-urlencode "form[password][second]=$temporary"
php bin/console dbal:run-sql "UPDATE admin_user SET temporary_password_expires_at = CURRENT_TIMESTAMP - INTERVAL 1 MINUTE WHERE id = $id" >/dev/null
request 302 user /admin
login user "$user" "$temporary"
request 302 user /admin/account/password
grep -qi '^location: .*/admin/login' "$work/headers"

printf 'Super-admin access, one-time passwords, profile changes, password changes, and session revocation passed.\n'
