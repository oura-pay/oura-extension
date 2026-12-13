#!/usr/bin/env bash
# Builds the upload zip for each store listing into dist/. Run from anywhere: scripts/package.sh
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION=0.1.0
OUT="$PWD/dist"
rm -rf "$OUT" && mkdir -p "$OUT"
zipdir() { (cd "$1" && zip -qr -X "$OUT/$2" "${@:3}" -x '*.DS_Store'); }

# WordPress.org: one folder named after the slug.
zipdir woocommerce "ourapayment-for-woocommerce-$VERSION.zip" ourapayment-for-woocommerce
# Adobe Commerce Marketplace: the module with composer.json at the zip root.
zipdir magento/Oura/Payments "ourapayment-magento-$VERSION.zip" .
# PrestaShop Addons: one folder named after the module (oura).
zipdir prestashop "ourapayment-prestashop-$VERSION.zip" oura
# OpenCart Marketplace / Extension Installer: an upload/ folder in a .ocmod.zip.
zipdir opencart "ourapayment-opencart-$VERSION.ocmod.zip" upload LICENSE
# CS-Cart Marketplace: app/, design/ and var/ at the zip root.
zipdir cs-cart "ourapayment-cscart-$VERSION.zip" app design var LICENSE

ls -1 "$OUT"
