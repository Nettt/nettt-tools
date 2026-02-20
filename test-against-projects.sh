#!/bin/bash

# Test nettt-tools package against all Laravel 12 projects in ~/Herd/
# Usage: ./test-against-projects.sh [--install] [--dry-run]

PACKAGE_PATH="/Users/marchensen/Herd/nettt-tools"
HERD_PATH="$HOME/Herd"
INSTALL_MODE=false
DRY_RUN=false

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Parse arguments
for arg in "$@"; do
    case $arg in
        --install)
            INSTALL_MODE=true
            shift
            ;;
        --dry-run)
            DRY_RUN=true
            shift
            ;;
    esac
done

echo -e "${BLUE}=== Testing nettt/nettt-tools against Laravel 12 projects ===${NC}"
echo ""

# Track results
COMPATIBLE=()
INCOMPATIBLE=()
SKIPPED=()

for dir in "$HERD_PATH"/*/; do
    project=$(basename "$dir")

    # Skip nettt-tools itself
    if [ "$project" = "nettt-tools" ]; then
        continue
    fi

    # Check if it's a Laravel project
    if [ ! -f "$dir/composer.json" ]; then
        continue
    fi

    # Check Laravel version
    laravel_version=$(grep -E '"laravel/framework"' "$dir/composer.json" 2>/dev/null | head -1 | sed 's/.*: *"\([^"]*\)".*/\1/')

    if [ -z "$laravel_version" ]; then
        continue
    fi

    # Only test Laravel 12 projects
    if [[ ! "$laravel_version" =~ ^[\^~]?12 ]]; then
        SKIPPED+=("$project (Laravel $laravel_version)")
        continue
    fi

    echo -e "${YELLOW}Testing: $project${NC}"

    if [ "$DRY_RUN" = true ]; then
        echo "  [DRY-RUN] Would test $project"
        COMPATIBLE+=("$project")
        continue
    fi

    cd "$dir"

    # Create backup of composer.json
    cp composer.json composer.json.backup

    # Add path repository if not exists
    if ! grep -q "nettt-tools" composer.json; then
        # Use PHP to add the repository properly
        php -r "
        \$json = json_decode(file_get_contents('composer.json'), true);
        if (!isset(\$json['repositories'])) {
            \$json['repositories'] = [];
        }
        // Check if path repo already exists
        \$hasRepo = false;
        foreach (\$json['repositories'] as \$repo) {
            if (isset(\$repo['url']) && strpos(\$repo['url'], 'nettt-tools') !== false) {
                \$hasRepo = true;
                break;
            }
        }
        if (!\$hasRepo) {
            array_unshift(\$json['repositories'], [
                'type' => 'path',
                'url' => '$PACKAGE_PATH',
                'options' => ['symlink' => true]
            ]);
        }
        file_put_contents('composer.json', json_encode(\$json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . \"\n\");
        " 2>/dev/null
    fi

    # Try to require the package (dry-run first)
    output=$(composer require nettt/nettt-tools:@dev --dry-run 2>&1)
    exit_code=$?

    if [ $exit_code -eq 0 ]; then
        echo -e "  ${GREEN}✓ Compatible${NC}"
        COMPATIBLE+=("$project")

        if [ "$INSTALL_MODE" = true ]; then
            echo "  Installing..."
            composer require nettt/nettt-tools:@dev --no-interaction 2>&1 | tail -3
        fi
    else
        echo -e "  ${RED}✗ Incompatible${NC}"
        # Extract error reason
        error_reason=$(echo "$output" | grep -E "(Problem|requires|Conclusion)" | head -3)
        echo "  Error: $error_reason"
        INCOMPATIBLE+=("$project")
    fi

    # Restore original composer.json if not in install mode
    if [ "$INSTALL_MODE" = false ]; then
        mv composer.json.backup composer.json
    else
        rm -f composer.json.backup
    fi

    echo ""
done

# Summary
echo -e "${BLUE}=== Summary ===${NC}"
echo ""
echo -e "${GREEN}Compatible (${#COMPATIBLE[@]}):${NC}"
for p in "${COMPATIBLE[@]}"; do
    echo "  - $p"
done

echo ""
echo -e "${RED}Incompatible (${#INCOMPATIBLE[@]}):${NC}"
for p in "${INCOMPATIBLE[@]}"; do
    echo "  - $p"
done

echo ""
echo -e "${YELLOW}Skipped - not Laravel 12 (${#SKIPPED[@]}):${NC}"
for p in "${SKIPPED[@]}"; do
    echo "  - $p"
done
