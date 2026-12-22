#!/bin/sh
set -eu
# Cron starts jobs with an empty environment, so hand the settings over in a private file.
umask 077
printenv | grep -E '^(DB|EBAY)_' > /etc/environment
exec cron -f
