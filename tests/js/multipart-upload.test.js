import { describe, expect, it, vi } from 'vitest';

import {
  buildParts,
  calculatePartSize,
  uploadMultipart,
} from '../../assets/multipart-upload.js';

describe('multipart upload', () => {
  it('uses 64 MiB parts and stays within the 10,000 part S3 limit', () => {
    expect(calculatePartSize(1)).toBe(64 * 1024 * 1024);
    expect(buildParts(130 * 1024 * 1024, 64 * 1024 * 1024)).toEqual([
      { partNumber: 1, start: 0, end: 64 * 1024 * 1024 },
      { partNumber: 2, start: 64 * 1024 * 1024, end: 128 * 1024 * 1024 },
      { partNumber: 3, start: 128 * 1024 * 1024, end: 130 * 1024 * 1024 },
    ]);
    expect(buildParts(0, 64 * 1024 * 1024)).toEqual([]);
  });

  it('uploads file slices with at most four active requests and returns ordered ETags', async () => {
    let active = 0;
    let maximumActive = 0;
    const file = {
      size: 10,
      slice: vi.fn((start, end) => ({ start, end })),
    };

    const result = await uploadMultipart({
      file,
      partSize: 2,
      concurrency: 4,
      signParts: async (numbers) => numbers.map((partNumber) => ({ partNumber, url: `signed:${partNumber}` })),
      uploadPart: async ({ partNumber, body }) => {
        active += 1;
        maximumActive = Math.max(maximumActive, active);
        await new Promise((resolve) => setTimeout(resolve, 2));
        active -= 1;
        expect(body).toEqual({ start: (partNumber - 1) * 2, end: partNumber * 2 });
        return `etag-${partNumber}`;
      },
    });

    expect(maximumActive).toBe(4);
    expect(result).toEqual([
      { partNumber: 1, eTag: 'etag-1' },
      { partNumber: 2, eTag: 'etag-2' },
      { partNumber: 3, eTag: 'etag-3' },
      { partNumber: 4, eTag: 'etag-4' },
      { partNumber: 5, eTag: 'etag-5' },
    ]);
  });
});
