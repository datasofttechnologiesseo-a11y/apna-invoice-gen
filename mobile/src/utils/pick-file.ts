import * as DocumentPicker from 'expo-document-picker';

import type { PickedFile } from '@/api/purchases';

/** One file from the phone, or null when nothing was chosen. The server checks what it is. */
export async function pickFile(): Promise<PickedFile | null> {
  const res = await DocumentPicker.getDocumentAsync({ type: '*/*', copyToCacheDirectory: true, multiple: false });
  const a = res.canceled ? undefined : res.assets?.[0];
  return a ? { uri: a.uri, name: a.name, type: a.mimeType ?? 'application/octet-stream' } : null;
}
