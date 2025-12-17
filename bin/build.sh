#!/bin/bash

# Apex Optimize Build Script

PLUGIN_SLUG="apex-optimize"
BUILD_DIR="build_tmp"
ZIP_NAME="apex-optimize.zip"

echo ">>> Starting Build for $PLUGIN_SLUG..."

# 1. Cleanup previous build
rm -rf $BUILD_DIR
rm -f $ZIP_NAME

# 2. Create Temp Dir
mkdir -p $BUILD_DIR/$PLUGIN_SLUG

# 3. Copy Files
echo ">>> Copying files..."
rsync -av --progress . $BUILD_DIR/$PLUGIN_SLUG \
    --exclude '.git' \
    --exclude '.gitignore' \
    --exclude '.vscode' \
    --exclude 'bin' \
    --exclude 'build_tmp' \
    --exclude '*verify*.php' \
    --exclude 'task.md' \
    --exclude 'implementation_plan.md' \
    --exclude 'walkthrough.md'

# 4. Install No-Dev Dependencies
echo ">>> Installing Production Dependencies..."
cd $BUILD_DIR/$PLUGIN_SLUG
composer install --no-dev --optimize-autoloader
rm -f composer.lock composer.json

# 5. Zip
echo ">>> Zipping..."
cd ..
zip -r ../$ZIP_NAME $PLUGIN_SLUG

# 6. Cleanup
cd ..
rm -rf $BUILD_DIR

echo ">>> Build Complete: $ZIP_NAME"
