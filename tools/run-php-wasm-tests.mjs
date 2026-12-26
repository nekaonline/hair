import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {PHP} from '@php-wasm/universal';
import {loadNodeRuntime, useHostFilesystem} from '@php-wasm/node';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const php = new PHP(await loadNodeRuntime('8.3'));
useHostFilesystem(php);
const response = await php.run({scriptPath:path.join(root, 'tests/run.php'), env:{HAIR_WASM:'1'}});
process.stdout.write(response.text);
if (response.errors) process.stderr.write(response.errors);
process.exit(response.exitCode || 0);
