import { readFile } from 'node:fs/promises';
import { describe, expect, it } from 'vitest';

describe('V1 archive boundary', () => {
  it('never reads or opens the selected ZIP', async () => {
    const source = await readFile(new URL('../../assets/admin.js', import.meta.url), 'utf8');
    expect(source).not.toMatch(/arrayBuffer|FileReader|JSZip|\.text\s*\(/);
    expect(source).toContain('uploadMultipart');
  });
});
