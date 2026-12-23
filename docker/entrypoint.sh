#!/bin/sh
set -eu

as_app() { setpriv --reuid=www-data --regid=www-data --init-groups "$@"; }

# Le service web prépare tout ; le traitement de fond démarre ensuite et réutilise ces fichiers.
if [ "$1" = apache2-foreground ]; then
    chown www-data:www-data var
    as_app mkdir -p var/home var/ssh
    chmod 700 var/ssh

    if [ ! -f var/secrets.env ]; then
        (
            umask 077
            php -r 'echo "APP_SECRET=", bin2hex(random_bytes(16)), "\nAPP_ENCRYPTION_KEY=", base64_encode(random_bytes(32)), "\n";' > var/secrets.env.tmp
        )
        chown www-data:www-data var/secrets.env.tmp
        mv var/secrets.env.tmp var/secrets.env
    fi
    [ -f var/ssh/id_ed25519 ] || as_app ssh-keygen -q -t ed25519 -N '' -C fabrique -f var/ssh/id_ed25519
fi

set -a
. /app/var/secrets.env
set +a

if [ "$1" = apache2-foreground ]; then
    # Le cache du volume peut venir d'une version précédente de l'image.
    rm -rf var/cache
    as_app php bin/console cache:clear --no-interaction
    as_app php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    if [ ! -f var/.compte-initial ]; then
        password=$(php -r 'echo bin2hex(random_bytes(8));')
        printf %s "$password" | as_app php bin/console app:user admin --admin --password-stdin > /dev/null
        as_app touch var/.compte-initial
        # Sans accent : PowerShell 5.1 les lit mal, et cette ligne doit pouvoir y être cherchée.
        echo "Compte initial. Identifiant : admin   Mot de passe : $password"
    fi
    exec "$@"
fi

exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
