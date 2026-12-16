#!/bin/sh
set -eu

test "${TRIP_ADMIN_SMOKE:-}" = 1
base=http://127.0.0.1:8000
work=$(mktemp -d)
name=
trap 'if [ -n "$name" ]; then rm -f -- "var/uploads/images/articles/$name"; fi; rm -f -- "$work/cookies" "$work/body" "$work/headers" "$work/picture.png"; rmdir "$work"' EXIT

request() {
    expected=$1
    path=$2
    shift 2
    actual=$(curl -sS --max-time 60 -D "$work/headers" -o "$work/body" -w '%{http_code}' "$base$path" "$@")
    if [ "$actual" != "$expected" ]; then
        printf '%s expected %s, got %s\n' "$path" "$expected" "$actual" >&2
        exit 1
    fi
}

admin() {
    request "$@" -b "$work/cookies" -c "$work/cookies"
}

form_token() {
    sed -n 's/.*name="editorial\[_token\]"[^>]*value="\([^"]*\)".*/\1/p' "$work/body" | head -n 1
}

wrapping_fields() {
    grep -Eq '<textarea[^>]*id="editorial_title"[^>]*wrap="soft"' "$work/body"
    grep -Eq '<textarea[^>]*id="editorial_summary"[^>]*wrap="soft"' "$work/body"
}

editor_controls() {
    grep -Fq 'Microsoft Word (.docx)' "$work/body"
    grep -Fq 'JPEG, PNG, or WebP' "$work/body"
    grep -Fq 'data-html-toggle' "$work/body"
    grep -Fq 'data-fullscreen-dialog' "$work/body"
    grep -Fq 'data-thumbnail-input' "$work/body"
    grep -Fq 'name="editorial[saveDraft]"' "$work/body"
    grep -Fq 'name="editorial[publish]"' "$work/body"
}

saved_thumbnail() {
    edit_path=$1
    thumbnail_path="${edit_path%/edit}/thumbnail"
    grep -Fq "src=\"$thumbnail_path\"" "$work/body"
    request 302 "$thumbnail_path"
    admin 200 "$thumbnail_path"
    grep -qi '^content-type: image/png' "$work/headers"
    php -r '$image = getimagesize($argv[1]); exit($image && 48 === $image[0] && 32 === $image[1] ? 0 : 1);' "$work/body"
    admin 200 "$edit_path"
}

published_controls() {
    grep -Fq '>Publish changes</button>' "$work/body"
    if grep -Fq 'name="editorial[saveDraft]"' "$work/body"; then return 1; fi
}

password=$(php -r 'echo bin2hex(random_bytes(24));')
email="article-editor-$(php -r 'echo bin2hex(random_bytes(6));')@example.test"
printf '%s\n%s\n' "$password" "$password" | php bin/console app:admin:create "$email" 'Word Editor Test' >/dev/null
php -r 'imagepng(imagecreatetruecolor(48, 32), $argv[1]);' "$work/picture.png"

request 302 /admin/articles/media -F "image=@$work/picture.png"
admin 200 /admin/login
login_csrf=$(sed -n 's/.*name="_csrf_token" value="\([^"]*\)".*/\1/p' "$work/body")
admin 302 /admin/login --data-urlencode "_csrf_token=$login_csrf" --data-urlencode "_username=$email" --data-urlencode "_password=$password"

admin 200 /admin/articles/new
grep -q 'src="/build/article-editor.js"' "$work/body"
wrapping_fields
editor_controls
upload_csrf=$(sed -n 's/.*data-upload-token="\([^"]*\)".*/\1/p' "$work/body")
csrf=$(form_token)
test -n "$upload_csrf"
test -n "$csrf"
request 200 /build/article-editor.js
admin 403 /admin/articles/media -F "image=@$work/picture.png"
admin 422 /admin/articles/media -H "X-CSRF-Token: $upload_csrf" -F 'image=not-an-image'
admin 201 /admin/articles/media -H "X-CSRF-Token: $upload_csrf" -F "image=@$work/picture.png"
name=$(php -r '$result = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR); echo basename($result["src"]);' "$work/body")
printf '%s\n' "$name" | grep -Eq '^[a-f0-9]{32}\.png$'
image_path="/admin/articles/media/$name"
body="<p><strong>Before</strong> <img src=\"$image_path\" alt=\"Inline garden photo\"> <em>after</em>.</p><table><tbody><tr><td>Example cell</td></tr></tbody></table>"
title=$(printf 'Article with\ninline image')

admin 303 /admin/articles/new --form-string "editorial[_token]=$csrf" \
    --form-string "editorial[title]=$title" --form-string "editorial[body]=$body" \
    --form-string 'editorial[saveDraft]=1' -F "editorial[image]=@$work/picture.png"
id=$(sed -n 's~^[Ll]ocation: .*/admin/articles/\([0-9]*\)/edit.*~\1~p' "$work/headers")
test -n "$id"
admin 200 /admin
grep -Fq 'Article with inline image' "$work/body"
request 404 "/news/$id/media/$name"
request 404 "/news/$id"
request 302 "$image_path"
admin 200 "$image_path"
grep -qi '^content-type: image/png' "$work/headers"

admin 200 "/admin/articles/$id/edit"
grep -Fq "$image_path" "$work/body"
saved_thumbnail "/admin/articles/$id/edit"
csrf=$(form_token)
admin 303 "/admin/articles/$id/edit" --data-urlencode "editorial[_token]=$csrf" \
    --data-urlencode 'editorial[title]=Article with inline image' --data-urlencode "editorial[body]=$body" --data-urlencode 'editorial[publish]=1'
request 301 "/news/$id"
grep -qi '^location: .*/news/'"$id"'-article-with-inline-image[[:space:]]*$' "$work/headers"
request 200 "/news/$id-article-with-inline-image"
grep -Fq "<strong>Before</strong> <span class=\"article-image\"><img src=\"/news/$id/media/$name\" alt=\"Inline garden photo\" /><span class=\"article-image-caption\" aria-hidden=\"true\">Inline garden photo</span></span> <em>after</em>" "$work/body"
grep -Fq '<td>Example cell</td>' "$work/body"
request 200 "/news/$id/media/$name"
grep -qi '^content-type: image/png' "$work/headers"
grep -qi '^cache-control:.*no-store' "$work/headers"

admin 200 /admin/articles/new
csrf=$(form_token)
admin 303 /admin/articles/new --data-urlencode "editorial[_token]=$csrf" \
    --data-urlencode 'editorial[title]=Other article' --data-urlencode 'editorial[body]=No inline image.' --data-urlencode 'editorial[publish]=1'
other_id=$(sed -n 's~^[Ll]ocation: .*/admin/articles/\([0-9]*\)/edit.*~\1~p' "$work/headers")
test -n "$other_id"
request 200 "/news/$other_id-other-article"
request 404 "/news/$other_id/media/$name"

admin 200 "/admin/articles/$id/edit"
published_controls
saved_thumbnail "/admin/articles/$id/edit"
csrf=$(form_token)
admin 422 "/admin/articles/$id/edit" --data-urlencode "editorial[_token]=$csrf" \
    --data-urlencode 'editorial[title]=Article with inline image' --data-urlencode "editorial[body]=$body" --data-urlencode 'editorial[saveDraft]=1'
request 200 "/news/$id/media/$name"
admin 200 "/admin/articles/$id/edit"
csrf=$(form_token)
admin 303 "/admin/articles/$id/edit" --data-urlencode "editorial[_token]=$csrf" \
    --data-urlencode 'editorial[title]=Updated public article' --data-urlencode "editorial[body]=$body" --data-urlencode 'editorial[publish]=1'
request 200 "/news/$id-article-with-inline-image"
grep -Fq 'Updated public article' "$work/body"

admin 200 /admin/projects/new
grep -q 'src="/build/article-editor.js"' "$work/body"
editor_controls
grep -q 'data-content-type="project"' "$work/body"
wrapping_fields
grep -q 'name="editorial\[startedAt\]"' "$work/body"
csrf=$(form_token)
project_title=$(printf 'Project with\ninline image')
admin 303 /admin/projects/new --form-string "editorial[_token]=$csrf" \
    --form-string "editorial[title]=$project_title" --form-string "editorial[body]=$body" \
    --form-string 'editorial[startedAt]=2026-12-11' --form-string 'editorial[saveDraft]=1' \
    -F "editorial[image]=@$work/picture.png"
project_edit=$(sed -n 's~^[Ll]ocation: \(/admin/projects/[0-9]*/edit\).*~\1~p' "$work/headers")
test -n "$project_edit"
project_path=/projects/project-with-inline-image
request 404 "$project_path"
request 404 "$project_path/media/$name"

admin 200 "$project_edit"
wrapping_fields
grep -Eq '<textarea[^>]*id="editorial_title"[^>]*>Project with inline image</textarea>' "$work/body"
grep -Fq "$image_path" "$work/body"
grep -Eq '<input[^>]*id="editorial_startedAt"[^>]*value="2026-12-11"' "$work/body"
saved_thumbnail "$project_edit"
csrf=$(form_token)
admin 303 "$project_edit" --data-urlencode "editorial[_token]=$csrf" \
    --data-urlencode 'editorial[title]=Project with inline image' --data-urlencode "editorial[body]=$body" \
    --data-urlencode 'editorial[publish]=1'
request 200 "$project_path"
grep -Fq "<strong>Before</strong> <img src=\"$project_path/media/$name\" alt=\"Inline garden photo\" /> <em>after</em>" "$work/body"
grep -Fq '<td>Example cell</td>' "$work/body"
request 200 "$project_path/media/$name"
grep -qi '^content-type: image/png' "$work/headers"
grep -qi '^cache-control:.*no-store' "$work/headers"

admin 200 "$project_edit"
published_controls
saved_thumbnail "$project_edit"
csrf=$(form_token)
admin 303 "$project_edit" --data-urlencode "editorial[_token]=$csrf" \
    --data-urlencode 'editorial[title]=Project with inline image' --data-urlencode 'editorial[body]=Removed image.' \
    --data-urlencode 'editorial[publish]=1'
request 404 "$project_path/media/$name"

printf 'Article and project editor routes, image validation, and publication checks passed.\n'
