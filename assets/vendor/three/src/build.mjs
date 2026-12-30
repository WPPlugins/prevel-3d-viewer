/*
 * Builds the files in assets/vendor/three/ from the official "three" npm package.
 *
 *   cd assets/vendor/three/src
 *   npm ci
 *   npm run build
 *
 * Three.js is published only as ES modules. WordPress loads this plugin's scripts as
 * plain deferred scripts, so each module is bundled into one plain file and minified.
 * Nothing in the library is changed. The readable source of every line is in the npm
 * package (node_modules/three after "npm ci") and at https://github.com/mrdoob/three.js.
 *
 * - three.min.js puts the parts of Three.js that the viewer and the loaders use in
 *   window.PR3D_THREE. The name is our own, so another plugin's window.THREE is neither
 *   replaced nor used. The list of parts is read from the source files, not kept by hand.
 * - Every other file adds one class to window.PR3D_THREE, so a page loads only the
 *   loader of the format it shows. The FBX file includes fflate, which that loader needs.
 * - draco/ and LICENSE.txt are copied from the package as they are.
 */

import { build } from 'esbuild';
import { copyFileSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const out = join( here, '..' );
const three = join( here, 'node_modules', 'three' );
const addons = join( three, 'examples', 'jsm' );
const version = JSON.parse( readFileSync( join( three, 'package.json' ), 'utf8' ) ).version;

// Output file => class, module inside examples/jsm.
const parts = {
	'OrbitControls.min.js': [ 'OrbitControls', 'controls/OrbitControls.js' ],
	'GLTFLoader.min.js': [ 'GLTFLoader', 'loaders/GLTFLoader.js' ],
	'DRACOLoader.min.js': [ 'DRACOLoader', 'loaders/DRACOLoader.js' ],
	'STLLoader.min.js': [ 'STLLoader', 'loaders/STLLoader.js' ],
	'OBJLoader.min.js': [ 'OBJLoader', 'loaders/OBJLoader.js' ],
	'FBXLoader.min.js': [ 'FBXLoader', 'loaders/FBXLoader.js' ],
};

const used = new Set();

// In the loader files, "three" is the object three.min.js has already created.
const sharedThree = {
	name: 'shared-three',
	setup( b ) {
		b.onResolve( { filter: /^three$/ }, () => ( { path: 'three', namespace: 'shared' } ) );
		b.onLoad( { filter: /.*/, namespace: 'shared' }, () => ( { contents: 'module.exports = window.PR3D_THREE;' } ) );
		b.onLoad( { filter: /[\\/]examples[\\/]jsm[\\/].*\.js$/ }, ( { path } ) => {
			const contents = readFileSync( path, 'utf8' );
			for ( const [ , names ] of contents.matchAll( /^import \{([^}]+)\} from 'three';/gm ) ) {
				names.split( ',' ).map( ( name ) => name.trim() ).filter( Boolean ).forEach( ( name ) => used.add( name ) );
			}
			return { contents, loader: 'js' };
		} );
	},
};

function options( file, contents, title ) {
	return {
		stdin: { contents, resolveDir: here },
		outfile: join( out, file ),
		bundle: true,
		minify: true,
		format: 'iife',
		target: 'es2020',
		// DRACOLoader builds default decoder addresses from its own address; the viewer always sets the real one.
		define: { 'import.meta.url': 'document.baseURI' },
		legalComments: 'inline',
		banner: { js: `/*! ${ title } | MIT | Source: https://github.com/mrdoob/three.js/tree/r${ version.split( '.' )[ 1 ] } | Built by src/build.mjs */` },
		logLevel: 'warning',
	};
}

for ( const [ file, [ name, module ] ] of Object.entries( parts ) ) {
	await build( {
		...options(
			file,
			`import { ${ name } } from ${ JSON.stringify( join( addons, module ) ) };\nwindow.PR3D_THREE.${ name } = ${ name };`,
			`Three.js ${ version } ${ name }`
		),
		plugins: [ sharedThree ],
	} );
}

// The viewer's own use of Three.js: every THREE.Name in viewer.js that is not one of the parts above.
const own = Object.values( parts ).map( ( [ name ] ) => name );
for ( const [ , name ] of readFileSync( join( out, '..', '..', 'js', 'viewer.js' ), 'utf8' ).matchAll( /\bTHREE\.([A-Za-z]\w*)/g ) ) {
	if ( ! own.includes( name ) ) {
		used.add( name );
	}
}

const names = [ ...used ].sort().join( ', ' );
await build( options( 'three.min.js', `import { ${ names } } from 'three';\nwindow.PR3D_THREE = { ${ names } };`, `Three.js ${ version }` ) );

copyFileSync( join( three, 'LICENSE' ), join( out, 'LICENSE.txt' ) );
for ( const file of [ 'draco_decoder.wasm', 'draco_wasm_wrapper.js' ] ) {
	copyFileSync( join( addons, 'libs', 'draco', 'gltf', file ), join( out, 'draco', file ) );
}

console.log( `Three.js ${ version }: ${ used.size } names in three.min.js, ${ Object.keys( parts ).length } parts.` );
