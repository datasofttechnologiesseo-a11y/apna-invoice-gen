import { File, Paths } from 'expo-file-system';

/**
 * Small JSON files in the app's own folder. A missing file reads as empty. One
 * that cannot be read gives way to the copy being written when the phone
 * stopped, and is set aside (.bad) rather than written over.
 */
export async function readJson<T>(name: string): Promise<T | null> {
  const at = (n: string) => new File(Paths.document, n);
  try {
    if (at(name).exists) return JSON.parse(await at(name).text()) as T;
  } catch {
    try {
      await at(name).move(at(`${name}.bad`), { overwrite: true });
    } catch {
      // Leave it where it is.
    }
  }
  try {
    return at(`${name}.new`).exists ? (JSON.parse(await at(`${name}.new`).text()) as T) : null;
  } catch {
    return null;
  }
}

let last: Promise<unknown> = Promise.resolve();

/** Written beside the old file first, so a phone switched off midway never loses it. */
export function writeJson(name: string, value: unknown): Promise<void> {
  // One at a time: two saves at once would write into the same new file.
  const mine = last.then(() => write(name, value));
  last = mine.catch(() => {});
  return mine;
}

async function write(name: string, value: unknown) {
  const next = new File(Paths.document, `${name}.new`);
  if (next.exists) next.delete();
  next.create();
  next.writeSync(JSON.stringify(value));
  await next.move(new File(Paths.document, name), { overwrite: true });
}

export function removeFile(name: string) {
  try {
    const file = new File(Paths.document, name);
    if (file.exists) file.delete();
  } catch {
    // Nothing to remove.
  }
}
