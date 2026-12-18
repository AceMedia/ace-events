#!/usr/bin/env python3
"""Test a release ZIP in WordPress Playground at a given PHP and WordPress version.

    python3 tests/playground/run.py dist/ace-events-0.13.0.zip --php 8.1 --wp 6.5

Extracts the ZIP, mounts it as the plugin, activates it, loads the sample content, runs
tests/functional.php inside WordPress and checks the runtime versions. Exit 0 only when every
check passes. Needs Node (npx fetches @wp-playground/cli).
"""
import argparse, json, pathlib, subprocess, sys, tempfile, zipfile

HERE = pathlib.Path(__file__).resolve().parent
ROOT = HERE.parent.parent

ap = argparse.ArgumentParser()
ap.add_argument('zip'); ap.add_argument('--php', default='8.3'); ap.add_argument('--wp', default='latest')
a = ap.parse_args()

work = pathlib.Path(tempfile.mkdtemp(prefix='ace-events-pg-'))
zipfile.ZipFile(a.zip).extractall(work)
plugin = work / 'ace-events'
tests = r'''<?php
require_once '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
echo 'RUNTIME php=' . PHP_VERSION . ' wp=' . get_bloginfo( 'version' ) . "\n";
echo is_plugin_active( 'ace-events/ace-events.php' ) ? "ACTIVE yes\n" : "ACTIVE no\n";
require '/wordpress/ace-tests/functional.php';
'''
page = r'''<?php
require_once '/wordpress/wp-load.php';
echo 'EVENTS ' . count( get_posts( array( 'post_type' => 'ace_event', 'numberposts' => -1 ) ) ) . "\n";
$html = do_shortcode( get_post( (int) get_option( 'page_on_front' ) )->post_content );
echo 'PAGE map=' . ( false !== strpos( $html, 'ace-events-map' ) ? 1 : 0 ) . ' list=' . ( false !== strpos( $html, 'Folk night' ) ? 1 : 0 ) . ' form=' . ( false !== strpos( $html, 'ace_events_website' ) ? 1 : 0 ) . "\n";
'''
CAPTURE = "<?php ob_start(); register_shutdown_function( static function () { file_put_contents( '/wordpress/ace-out/result.txt', ob_get_clean(), FILE_APPEND ); } ); ?>"
cap = lambda code: CAPTURE + code
(work / 'out').mkdir()
bp = {"preferredVersions": {"php": a.php, "wp": a.wp}, "steps": [
    {"step": "activatePlugin", "pluginPath": "ace-events/ace-events.php"},
    {"step": "setSiteOptions", "options": {"permalink_structure": "/%postname%/"}},
    {"step": "runPHP", "code": cap(tests)},
    {"step": "runPHP", "code": cap((HERE / 'sample-content.php').read_text())},
    {"step": "runPHP", "code": cap(page)},
]}
(work / 'blueprint.json').write_text(json.dumps(bp))
cmd = ['npx', '-y', '@wp-playground/cli@latest', 'run-blueprint', '--blueprint=' + str(work / 'blueprint.json'),
       '--mount=%s:/wordpress/wp-content/plugins/ace-events' % plugin, '--mount=%s:/wordpress/ace-tests' % (ROOT / 'tests'), '--mount=%s:/wordpress/ace-out' % (work / 'out'),
       '--php=' + a.php, '--wp=' + a.wp, '--verbosity=debug']
out = subprocess.run(cmd, capture_output=True, text=True, timeout=900)
res = work / 'out' / 'result.txt'
text = out.stdout + out.stderr + '\n' + (res.read_text() if res.exists() else '')
(work / 'log.txt').write_text(text)
lines = [l for l in text.splitlines() if l.startswith(('RUNTIME', 'ACTIVE', 'EVENTS', 'PAGE', 'FAIL')) or 'passed' in l or ' FAIL' in l]
print('\n'.join(lines)); print('log:', work / 'log.txt')
ok = out.returncode == 0 and any('all passed' in l for l in lines) and 'ACTIVE yes' in text and 'php=' + a.php in text and 'PAGE map=1 list=1 form=1' in text
sys.exit(0 if ok else 1)
