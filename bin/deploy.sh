#!/bin/bash

# Apex Optimize Local Deployment Script
# Usage: ./bin/deploy.sh

echo ">>> Searching for WordPress Container..."

# Try to find container by image name 'wordpress' or mapped port 8000
CONTAINER_ID=$(docker ps --format "{{.ID}} {{.Image}} {{.Ports}}" | grep -E "wordpress|:8000" | head -n 1 | awk '{print $1}')

if [ -z "$CONTAINER_ID" ]; then
    echo "ERROR: Could not find a running WordPress container."
    echo "Please ensure your Docker container is running and mapped to port 8000."
    exit 1
fi

echo ">>> Found Container: $CONTAINER_ID"

# Define Paths
PLUGIN_ZIP="apex-optimize.zip"
REMOTE_PATH="/var/www/html/wp-content/plugins"

if [ ! -f "$PLUGIN_ZIP" ]; then
    echo "ERROR: $PLUGIN_ZIP not found in current directory."
    exit 1
fi

# 1. Unzip Locally (More reliable)
echo ">>> Unzipping locally..."
rm -rf deploy_tmp
unzip -q "$PLUGIN_ZIP" -d deploy_tmp

if [ ! -d "deploy_tmp/apex-optimize" ]; then
    echo "ERROR: Unzip failed or unexpected structure."
    exit 1
fi

# 2. Copy Folder
echo ">>> Copying plugin folder to container..."
# Remove old version if exists
docker exec "$CONTAINER_ID" rm -rf "$REMOTE_PATH/apex-optimize"
docker cp "deploy_tmp/apex-optimize" "$CONTAINER_ID:$REMOTE_PATH/"

# 3. Cleanup Local
rm -rf deploy_tmp

# 4. Fix Permissions (assuming www-data)
echo ">>> Fixing permissions..."
docker exec "$CONTAINER_ID" chown -R www-data:www-data "$REMOTE_PATH/apex-optimize"

# 5. Activate (if WP-CLI exists)
if docker exec "$CONTAINER_ID" which wp > /dev/null; then
    echo ">>> Activating plugin via WP-CLI..."
    docker exec -u www-data "$CONTAINER_ID" wp plugin activate apex-optimize
    echo ">>> Plugin Activated!"
else
    echo ">>> WP-CLI not found. Please activate 'Apex Optimize' manually in the WordPress Admin."
fi

# 6. Clear OPcache (restart Apache gracefully)
echo ">>> Restarting Apache to clear OPcache..."
docker exec "$CONTAINER_ID" apachectl graceful 2>/dev/null || echo "    (Apache restart skipped)"

echo ">>> Deployment Complete. Check http://localhost:8080/wp-admin/plugins.php"
