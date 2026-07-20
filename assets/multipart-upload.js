const MIB = 1024 * 1024;
const DEFAULT_PART_SIZE = 64 * MIB;

export function calculatePartSize(fileSize) {
  if (!Number.isFinite(fileSize) || fileSize <= 0) {
    return DEFAULT_PART_SIZE;
  }

  const required = Math.ceil(fileSize / 10000);
  return Math.max(DEFAULT_PART_SIZE, Math.ceil(required / MIB) * MIB);
}

export function buildParts(fileSize, partSize) {
  if (!Number.isFinite(fileSize) || fileSize <= 0) {
    return [];
  }
  if (!Number.isFinite(partSize) || partSize <= 0) {
    throw new TypeError('partSize must be positive.');
  }

  const parts = [];
  for (let start = 0, partNumber = 1; start < fileSize; start += partSize, partNumber += 1) {
    parts.push({
      partNumber,
      start,
      end: Math.min(fileSize, start + partSize),
    });
  }
  return parts;
}

export async function uploadMultipart({
  file,
  partSize,
  signParts,
  uploadPart,
  concurrency = 4,
  retries = 2,
  signal,
  onProgress = () => {},
}) {
  const parts = buildParts(file.size, partSize);
  if (parts.length === 0) {
    throw new TypeError('The selected ZIP is empty.');
  }

  const signedUrls = new Map();
  for (let offset = 0; offset < parts.length; offset += 20) {
    const numbers = parts.slice(offset, offset + 20).map(({ partNumber }) => partNumber);
    const signed = await signParts(numbers);
    signed.forEach(({ partNumber, url }) => signedUrls.set(partNumber, url));
  }

  let cursor = 0;
  let transferred = 0;
  const completed = [];

  async function worker() {
    while (cursor < parts.length) {
      if (signal?.aborted) throw signal.reason ?? new DOMException('Upload cancelled.', 'AbortError');
      const part = parts[cursor];
      cursor += 1;
      let attempt = 0;
      let eTag;

      while (attempt <= retries) {
        try {
          if (attempt > 0) {
            const [fresh] = await signParts([part.partNumber]);
            signedUrls.set(part.partNumber, fresh.url);
          }
          const body = file.slice(part.start, part.end);
          eTag = await uploadPart({
            partNumber: part.partNumber,
            url: signedUrls.get(part.partNumber),
            body,
            signal,
          });
          break;
        } catch (error) {
          attempt += 1;
          if (attempt > retries || signal?.aborted) throw error;
        }
      }

      completed.push({ partNumber: part.partNumber, eTag });
      transferred += part.end - part.start;
      onProgress({ transferred, total: file.size });
    }
  }

  const workerCount = Math.min(Math.max(1, concurrency), 4, parts.length);
  await Promise.all(Array.from({ length: workerCount }, () => worker()));
  return completed.sort((left, right) => left.partNumber - right.partNumber);
}
