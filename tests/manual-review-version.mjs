import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import { spawnSync } from 'node:child_process';
import reviewVersion from '../assets/js/ediworman-review-version.js';

const fixtures = [
  ['', '', ''],
  ['Quotes " and backslashes \\', '<!-- wp:paragraph --><p>A &amp; B</p><!-- /wp:paragraph -->', 'Extrait 🌱'],
  ['α\r\n日本語', 'One\rTwo\nThree\u2028Four\u2029', 'A\tB\nC'],
  ['Long', 'A 🌱'.repeat(10000), 'End'],
];
const canonical = [
  ['Block', '<!-- wp:paragraph -->\n<p>Same paragraph</p>\n<!-- /wp:paragraph -->', ''],
  ['Block', '<!-- wp:paragraph {"dropCap":true} -->\n<p>Same paragraph</p>\n<!-- /wp:paragraph -->', ''],
  ['Block', '<!-- wp:image {"caption":"A  B","id":13} /-->', ''],
];
const versions = [...fixtures, ...canonical].map((fields) =>
  'v1:' + crypto.createHash('sha256')
    .update(JSON.stringify(fields.map((text) => text.replace(/\r\n?/g, '\n'))))
    .digest('hex'),
);
fixtures.push(
  ['Block', '<!--  wp:paragraph  { "dropCap": false } -->\n<p>Same paragraph</p>\n<!-- /wp:paragraph -->', ''],
  ['Block', '<!-- wp:paragraph { "dropCap": true } -->\n<p>Same paragraph</p>\n<!-- /wp:paragraph -->', ''],
  ['Block', '<!-- wp:image { "caption": "A  B", "id": 13 } /-->', ''],
);
assert.deepEqual(fixtures.map((fields) => reviewVersion(...fields)), versions);

const php = spawnSync(process.argv[2] || 'php', ['-r', `
define( 'ABSPATH', __DIR__ );
function wp_json_encode( $value, $flags ) {
    return json_encode( $value, $flags );
}
require 'includes/class-ediworman-manual-review.php';
$versions = array();
foreach ( json_decode( file_get_contents( 'php://stdin' ), true ) as $fields ) {
    $versions[] = EDIWORMAN_Manual_Review::version( array_combine( array( 'post_title', 'post_content', 'post_excerpt' ), $fields ) );
}
echo json_encode( $versions );`], { encoding: 'utf8', input: JSON.stringify(fixtures) });
assert.equal(php.status, 0, php.error?.message || php.stderr);
assert.deepEqual(JSON.parse(php.stdout), versions);
console.log(`${fixtures.length} PHP and JavaScript review fingerprints agree with SHA-256.`);
