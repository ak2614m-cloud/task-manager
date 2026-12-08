#!/bin/sh
# Runs every time the api container starts.
set -e

# Create/update the tables (MySQL is already up, docker-compose waits for its healthcheck)
php artisan migrate --force

# Add the demo users and tasks only the first time (when there are no users yet)
USER_COUNT=$(php artisan tinker --execute="echo \App\Models\User::count();" | tail -n 1)
if [ "$USER_COUNT" = "0" ]; then
    echo "Empty database, adding demo data..."
    php artisan db:seed --force
fi

php artisan config:cache

# Start Apache in the foreground (keeps the container running)
exec apache2-foreground
