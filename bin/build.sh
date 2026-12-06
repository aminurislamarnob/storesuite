#!/usr/bin/env bash

# Exit if any command fails.
set -e

# Change to the expected directory.
cd "$(dirname "$0")"
cd ..
DIR=$(pwd)
BUILD_DIR="$DIR/build/storesuite"

# Enable nicer messaging for build status.
BLUE_BOLD='\033[1;34m'
GREEN_BOLD='\033[1;32m'
RED_BOLD='\033[1;31m'
YELLOW_BOLD='\033[1;33m'
COLOR_RESET='\033[0m'

error() {
    echo -e "\n${RED_BOLD}$1${COLOR_RESET}\n"
}
status() {
    echo -e "\n${BLUE_BOLD}$1${COLOR_RESET}\n"
}
success() {
    echo -e "\n${GREEN_BOLD}$1${COLOR_RESET}\n"
}
warning() {
    echo -e "\n${YELLOW_BOLD}$1${COLOR_RESET}\n"
}

status "💃 Time to build the StoreSuite ZIP file 🕺"

# remove the build directory if exists and create one
rm -rf "$DIR/build"
mkdir -p "$BUILD_DIR"

# Run the build.
# status "Installing dependencies... 📦"
# npm install

status "Generating build... 👷‍♀️"
status "Installing node dependencies... 📦"
npm install
npm run build

status "Generating build... 👷‍♀️"

# Copy the plugin as the release workflow (.github/workflows/deploy.yml) does:
# everything except what .distignore lists, so new folders such as modules/
# ship without editing this script. vendor/ is skipped because the local one
# holds the dev packages; it is installed below without them.
status "Copying files... ✌️"
rsync -rc --exclude-from=.distignore --exclude=/vendor ./ "$BUILD_DIR/"

# Install composer dependencies. .distignore keeps the Composer files out of
# the ZIP, so they are copied in for the install and removed after it.
status "Installing dependencies... 📦"
cp composer.json composer.lock "$BUILD_DIR/"
cd "$BUILD_DIR"
composer install --optimize-autoloader --no-dev -q
rm composer.json composer.lock

# go one up, to the build dir
status "Creating archive... 🎁"
cd ..
zip -r -q storesuite.zip storesuite

# remove the source directory
rm -rf storesuite

success "Done. You've built My StoreSuite! 🎉 "
echo -e "\n${BLUE_BOLD}File Path${COLOR_RESET}: ${YELLOW_BOLD}$(pwd)/storesuite.zip${COLOR_RESET} \n"
