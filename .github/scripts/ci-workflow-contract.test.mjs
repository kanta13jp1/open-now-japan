import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const repoRoot = path.resolve(
	path.dirname( fileURLToPath( import.meta.url ) ),
	'..',
	'..'
);
const ciWorkflowPath = path.join( repoRoot, '.github', 'workflows', 'ci.yml' );
const distignorePath = path.join( repoRoot, '.distignore' );

const ciText = fs.readFileSync( ciWorkflowPath, 'utf8' );
const distignoreEntries = new Set(
	fs
		.readFileSync( distignorePath, 'utf8' )
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( ( line ) => line.length > 0 && ! line.startsWith( '#' ) )
);

function extractPathsIgnore( yamlText, eventName ) {
	const lines = yamlText.split( /\r?\n/ );
	let inEvent = false;
	let eventIndent = -1;
	let inPathsIgnore = false;
	let pathsIndent = -1;
	const entries = [];

	for ( const line of lines ) {
		if ( ! line.trim() || line.trim().startsWith( '#' ) ) {
			continue;
		}
		const indent = line.length - line.trimStart().length;
		const trimmed = line.trim();

		if ( ! inEvent ) {
			if ( trimmed === `${ eventName }:` ) {
				inEvent = true;
				eventIndent = indent;
			}
			continue;
		}

		if ( indent <= eventIndent ) {
			break;
		}

		if ( ! inPathsIgnore ) {
			if ( trimmed === 'paths-ignore:' ) {
				inPathsIgnore = true;
				pathsIndent = indent;
			}
			continue;
		}

		if ( indent <= pathsIndent ) {
			break;
		}

		if ( trimmed.startsWith( '- ' ) ) {
			entries.push(
				trimmed
					.slice( 2 )
					.trim()
					.replace( /^['"]|['"]$/g, '' )
			);
		}
	}

	return entries;
}

function extractJobBlock( yamlText, jobName ) {
	const lines = yamlText.split( /\r?\n/ );
	let inJobs = false;
	let inTarget = false;
	let jobIndent = -1;
	const block = [];

	for ( const line of lines ) {
		const trimmed = line.trim();
		const indent = line.length - line.trimStart().length;

		if ( ! inJobs ) {
			if ( trimmed === 'jobs:' && indent === 0 ) {
				inJobs = true;
			}
			continue;
		}

		if ( trimmed && indent === 0 ) {
			break;
		}

		if ( ! inTarget ) {
			if ( trimmed === `${ jobName }:` && indent > 0 ) {
				inTarget = true;
				jobIndent = indent;
			}
			continue;
		}

		if ( trimmed && indent <= jobIndent ) {
			break;
		}
		block.push( line );
	}

	return inTarget ? block.join( '\n' ) : null;
}

test( 'ci.yml declares least-privilege top-level permissions and workflow_dispatch', () => {
	assert.match( ciText, /^permissions:\r?\n\s+contents:\s*read$/m );
	assert.match( ciText, /^\s+workflow_dispatch:$/m );
} );

test( 'ci.yml configures PR-only concurrency cancellation', () => {
	assert.match( ciText, /^concurrency:\r?\n/m );
	assert.match(
		ciText,
		/cancel-in-progress:\s*\$\{\{\s*github\.event_name\s*==\s*'pull_request'\s*\}\}/
	);
} );

test( 'ci.yml preserves all three verification jobs with explicit timeout-minutes and artifact retention', () => {
	for ( const jobName of [
		'build-and-lint',
		'php-lint-and-test',
		'plugin-check',
	] ) {
		const block = extractJobBlock( ciText, jobName );
		assert.ok( block !== null, `Missing job definition: ${ jobName }` );
		assert.match(
			block,
			/^\s+timeout-minutes:\s*\d+$/m,
			`Missing timeout-minutes in ${ jobName }`
		);
		assert.match(
			block,
			/^\s+persist-credentials:\s*false$/m,
			`Missing persist-credentials: false in ${ jobName }`
		);
	}
	const phpBlock = extractJobBlock( ciText, 'php-lint-and-test' );
	assert.match(
		phpBlock,
		/php\s+tests\/test-onj-core\.php/,
		'php-lint-and-test must run core PHP unit tests'
	);
	assert.match( ciText, /^\s+retention-days:\s*\d+$/m );
} );

test( 'push and pull_request paths-ignore match and stay strictly within .distignore boundaries', () => {
	const pushIgnore = extractPathsIgnore( ciText, 'push' );
	const prIgnore = extractPathsIgnore( ciText, 'pull_request' );

	assert.ok( pushIgnore.length > 0, 'push.paths-ignore must not be empty' );
	assert.deepEqual(
		pushIgnore,
		prIgnore,
		'push and pull_request paths-ignore must match'
	);

	const forbiddenPatterns = [
		'readme.txt',
		'LICENSE',
		'SUPPORT.md',
		'CHANGELOG.md',
		'.distignore',
		'.editorconfig',
		'.github/workflows',
		'package.json',
		'package-lock.json',
		'src',
		'build',
		'includes',
		'tests',
	];

	for ( const pattern of pushIgnore ) {
		assert.ok(
			! pattern.endsWith( '.php' ) && ! pattern.includes( '*.php' ),
			`PHP files must never be ignored: ${ pattern }`
		);
		for ( const forbidden of forbiddenPatterns ) {
			assert.ok(
				pattern !== forbidden &&
					! pattern.startsWith( `${ forbidden }/` ),
				`Shipped or build-critical path must never be ignored: ${ pattern }`
			);
		}
		const topSegment = pattern.split( '/' )[ 0 ];
		assert.ok(
			distignoreEntries.has( topSegment ),
			`Ignored path "${ pattern }" (root "${ topSegment }") must be excluded in .distignore`
		);
	}
} );
