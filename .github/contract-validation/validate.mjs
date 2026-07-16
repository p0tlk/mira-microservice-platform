import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import Ajv2020 from 'ajv/dist/2020.js';
import addFormats from 'ajv-formats';

const schemaPath = 'contracts/report-requested.v1.schema.json';
const examplePath = 'contracts/report-requested.v1.example.json';
const expectedSha256 = '67803e3135aff8e80ef56b54cc3e796133777f4b3db7109bb03702d4ae436b71';

const schemaBytes = await readFile(schemaPath);
const actualSha256 = createHash('sha256').update(schemaBytes).digest('hex');

if (actualSha256 !== expectedSha256) {
  throw new Error(`Contract checksum drift: expected ${expectedSha256}, received ${actualSha256}.`);
}

const schema = JSON.parse(schemaBytes.toString('utf8'));
const example = JSON.parse(await readFile(examplePath, 'utf8'));
const ajv = new Ajv2020({ allErrors: true, strict: true });
addFormats(ajv);
const validate = ajv.compile(schema);

if (!validate(example)) {
  throw new Error(`Contract example is invalid: ${ajv.errorsText(validate.errors)}`);
}

console.log(`Validated ${schemaPath} (${actualSha256}) and its example.`);
