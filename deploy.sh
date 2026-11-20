#!/usr/bin/env bash
# Deploy the committed HEAD to the Octaward server (ow-01). See infra/octaward/README.md.
# ow-deploy builds the front-end, ships HEAD, and the server runs migrate + deploy-hooks.sh,
# switches atomically and rolls back automatically if /up fails.
exec ow-deploy "$@"
