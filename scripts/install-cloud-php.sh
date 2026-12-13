#!/usr/bin/env bash
set -euo pipefail
if command -v php >/dev/null && php -r 'exit(extension_loaded("pdo_mysql") ? 0 : 1);'; then
    php --ri pdo_mysql
    exit 0
fi

# Install Debian's signed PHP CLI and PDO MySQL packages in a user-writable directory.
. /etc/os-release
if [[ "$ID" != debian || "$VERSION_CODENAME" != trixie ]]; then
    echo 'Install PHP 8.2+ and pdo_mysql using your system package manager, then retry.' >&2
    exit 1
fi

runtime=/workspace/scratch/smartvisit-php
mkdir -p "$runtime/root"
mkdir -m 700 -p "$runtime/sessions"
staging=$(mktemp -d)
trap 'rm -rf "$staging"' EXIT
mkdir -p "$staging/lists/partial" "$staging/archives/partial" "$staging/apt.conf.d"
printf '%s\n' 'deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://deb.debian.org/debian trixie main' > "$staging/sources.list"
# Ignore host APT hooks that assume access to system caches.
printf 'Dir::Etc::parts "%s";\nDir::Etc::main "/dev/null";\nAcquire::Languages "none";\n' "$staging/apt.conf.d" > "$staging/apt.conf"
export APT_CONFIG="$staging/apt.conf"
apt_options=(
    -o "Dir::Etc::sourcelist=$staging/sources.list"
    -o Dir::Etc::sourceparts=-
    -o "Dir::State::lists=$staging/lists"
    -o "Dir::Cache::archives=$staging/archives"
    -o APT::Update::Error-Mode=any
)
/usr/bin/apt-get "${apt_options[@]}" update
(
    cd "$staging"
    /usr/bin/apt-get "${apt_options[@]}" download php8.4-cli php8.4-common php8.4-mysql libargon2-1
    for package in ./*.deb; do
        dpkg-deb -x "$package" "$runtime/root"
    done
)
cat > "$runtime/php" <<'PHP_WRAPPER'
#!/usr/bin/env bash
set -euo pipefail
runtime=/workspace/scratch/smartvisit-php
export LD_LIBRARY_PATH="$runtime/root/usr/lib/$(dpkg-architecture -qDEB_HOST_MULTIARCH)${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"
extensions=$("$runtime/root/usr/bin/php8.4" -n -r 'echo ini_get("extension_dir");')
exec "$runtime/root/usr/bin/php8.4" -n \
    -d "session.save_path=$runtime/sessions" \
    -d "extension_dir=$runtime/root$extensions" \
    -d extension=mysqlnd -d extension=pdo -d extension=pdo_mysql "$@"
PHP_WRAPPER
chmod +x "$runtime/php"
"$runtime/php" --ri pdo_mysql
