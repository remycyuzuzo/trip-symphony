#!/bin/sh
set -eu

test "${TRIP_ADMIN_SMOKE:-}" = 1
test "${MAILER_DSN:-}" = smtp://mailer:1025
base=http://127.0.0.1:8000
work=$(mktemp -d)
trap 'rm -f -- "$work/cookies" "$work/headers" "$work/body"; rmdir "$work"' EXIT

request() {
    expected=$1
    shift
    url=$1
    actual=$(curl -sS --max-time 60 -b "$work/cookies" -c "$work/cookies" -D "$work/headers" -o "$work/body" -w '%{http_code}' "$@")
    if [ "$actual" != "$expected" ]; then
        printf '%s expected HTTP %s, received %s\n' "$url" "$expected" "$actual" >&2
        grep -i '^location:' "$work/headers" >&2 || true
        exit 1
    fi
}

csrf() {
    sed -n "s/.*name=\"$1\"[^>]*value=\"\([^\"]*\)\".*/\1/p" "$work/body" | head -n 1
}

password=$(php -r 'echo bin2hex(random_bytes(24));')
email="editor-$(php -r 'echo bin2hex(random_bytes(6));')@example.test"
printf '%s\n%s\n' "$password" "$password" | php bin/console app:admin:create "$email" 'Feature Test' >/dev/null

request 200 "$base/"
grep -q '/our-impact/education-and-community-development' "$work/body"
grep -q 'class="hero-media"' "$work/body"
grep -q 'class="donation-action" href="/donate"' "$work/body"
grep -q 'href="/donate" class="public-donate"' "$work/body"
grep -q 'src="/images/trip-students-school-supplies.webp"' "$work/body"
grep -q '72.1%.*2022 census' "$work/body"
grep -q 'School visits in Buhuga and Nkumba' "$work/body"
grep -q '<summary>About us</summary>' "$work/body"
grep -q '<summary>Introduction videos</summary>' "$work/body"
grep -q '<summary>Our projects</summary>' "$work/body"
grep -q 'story-card-lead' "$work/body"
if grep -q 'href="/projects/garden-project"' "$work/body"; then exit 1; fi
request 301 "$base/impact.php"
grep -qi '^location: .*/our-impact/education-and-community-development' "$work/headers"
request 200 "$base/our-impact/education-and-community-development"
grep -q '2026-06-15' "$work/body"
request 200 "$base/images/educational-tour.jpg"
request 301 "$base/call-for-application-nurse-position-deadline-30-dec-2024.php"
grep -qi '^location: .*/careers/nurse-recruitment-2025' "$work/headers"
request 200 "$base/careers/nurse-recruitment-2025"
grep -q '2025-06-10' "$work/body"
request 200 "$base/media/nurse-recruitment-june-2025.pdf"
request 301 "$base/careers/nurse-recruitment-2024"
grep -Eiq '^location: .*/careers[[:space:]]*$' "$work/headers"

request 200 "$base/news"
grep -q 'Edited after import' "$work/body"
grep -q '/images/trip-story-placeholder.svg' "$work/body"
request 200 "$base/images/trip-story-placeholder.svg"
grep -qi '^content-type: image/svg+xml' "$work/headers"
request 301 "$base/stories"
grep -qi '^location: .*/news[[:space:]]*$' "$work/headers"
request 301 "$base/article.php?article_id=92"
grep -qi '^location: .*/news/92' "$work/headers"
request 301 "$base/article/92/example-article"
grep -qi '^location: .*/news/92' "$work/headers"
request 404 "$base/projects/garden-project"
request 200 "$base/about/board"
grep -q 'Example Member' "$work/body"
request 302 "$base/admin/staff"
request 200 "$base/admin/login"
token=$(csrf _csrf_token)
test -n "$token"
request 302 "$base/admin/login" --data-urlencode "_username=$email" --data-urlencode "_password=$password" --data-urlencode "_csrf_token=$token"
grep -Eiq '^location: .*/admin[[:space:]]*$' "$work/headers"

request 200 "$base/admin/articles/new"
token=$(csrf 'editorial\[_token\]')
test -n "$token"
request 303 "$base/admin/articles/new" --data-urlencode "editorial[_token]=$token" \
    --data-urlencode 'editorial[title]=New article draft' --data-urlencode 'editorial[body]=Example article body' \
    --data-urlencode 'editorial[saveDraft]=1'
id=$(sed -n 's~^[Ll]ocation: .*/admin/articles/\([0-9]*\)/edit.*~\1~p' "$work/headers")
test -n "$id"
request 404 "$base/news/$id"
request 404 "$base/article/$id/new-article-draft"
request 200 "$base/admin/articles/$id/edit"
token=$(csrf 'editorial\[_token\]')
test -n "$token"
request 303 "$base/admin/articles/$id/edit" --data-urlencode "editorial[_token]=$token" \
    --data-urlencode 'editorial[title]=Published example' --data-urlencode 'editorial[body]=Example article body' \
    --data-urlencode 'editorial[publish]=1'
request 301 "$base/news/$id"
grep -qi '^location: .*/news/'"$id"'-new-article-draft[[:space:]]*$' "$work/headers"
request 200 "$base/news/$id-new-article-draft"
grep -q 'Published example' "$work/body"

request 200 "$base/admin/projects/93/edit"
token=$(csrf 'editorial\[_token\]')
test -n "$token"
request 303 "$base/admin/projects/93/edit" --data-urlencode "editorial[_token]=$token" \
    --data-urlencode 'editorial[title]=Updated garden' --data-urlencode 'editorial[body]=Example project' \
    --data-urlencode 'editorial[publish]=1'
request 301 "$base/projects.php?project_title=Garden-Project"
grep -qi '^location: .*/projects/garden-project' "$work/headers"
request 200 "$base/projects/garden-project"
grep -q 'Updated garden' "$work/body"
request 200 "$base/news"
grep -q 'href="/projects/garden-project".*>Updated garden</a>' "$work/body"

request 200 "$base/admin/staff/new"
token=$(csrf 'staff\[_token\]')
test -n "$token"
request 303 "$base/admin/staff/new" --data-urlencode "staff[_token]=$token" \
    --data-urlencode 'staff[firstName]=Synthetic' --data-urlencode 'staff[lastName]=Employee' \
    --data-urlencode 'staff[position]=95' --data-urlencode 'staff[status]=active'
request 200 "$base/admin/staff"
grep -q 'Synthetic Employee' "$work/body"

request 200 "$base/contact-us"
grep -Fq 'href="tel:+250788557326"' "$work/body"
token=$(csrf 'contact\[_token\]')
test -n "$token"
request 303 "$base/contact-us" --data-urlencode "contact[_token]=$token" \
    --data-urlencode 'contact[name]=Example Sender' --data-urlencode 'contact[email]=sender@example.test' \
    --data-urlencode 'contact[subject]=TRIP feature test' --data-urlencode 'contact[message]=Local test email.'
request 200 "$base/contact-us"
grep -q 'Your message was sent' "$work/body"
curl -fsS http://mailer:8025/api/v1/messages | php -r '
$result = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
exit(1 === $result["total"] && "Message from the TRIP website" === $result["messages"][0]["Subject"] ? 0 : 1);
'

request 301 "$base/donate.php"
grep -Eiq '^location: .*/donate[[:space:]]*$' "$work/headers"
request 200 "$base/donate"
grep -q 'Sponsorship request' "$work/body"
token=$(csrf 'sponsorship\[_token\]')
test -n "$token"

sponsor() {
    expected=$1
    shift
    request "$expected" "$base/donate" --data-urlencode 'sponsorship[name]=Example Sponsor' \
        --data-urlencode 'sponsorship[email]=sponsor@example.test' --data-urlencode 'sponsorship[phone]=+250 700 000 000' \
        --data-urlencode 'sponsorship[students]=2' --data-urlencode 'sponsorship[duration]=1 year' "$@"
}

sponsor 422 --data-urlencode 'sponsorship[_token]=invalid'
grep -qi 'CSRF token is invalid' "$work/body"
sponsor 422 --data-urlencode "sponsorship[_token]=$token" --data-urlencode 'sponsorship[website]=spam'
grep -q 'The message could not be sent' "$work/body"
sponsor 303 --data-urlencode "sponsorship[_token]=$token"
request 200 "$base/donate"
grep -q 'Your sponsorship request was sent' "$work/body"
curl -fsS http://mailer:8025/api/v1/messages | php -r '
$result = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$messages = array_values(array_filter($result["messages"], static fn (array $message): bool => "Education sponsorship inquiry" === $message["Subject"]));
exit(2 === $result["total"] && 1 === count($messages) && $argv[1] === $messages[0]["To"][0]["Address"] ? 0 : 1);
' "${CONTACT_TO:-contact@trip-terimbere.org}"

printf 'Public content, redirects, editorial, contact, and sponsorship flow checks passed.\n'
