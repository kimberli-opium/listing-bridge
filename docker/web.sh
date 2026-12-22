#!/bin/sh
set -eu
printf '%s' "$WEB_PASSWORD" | htpasswd -ciB /etc/apache2/listing-bridge.htpasswd "$WEB_USER"
exec apache2-foreground
