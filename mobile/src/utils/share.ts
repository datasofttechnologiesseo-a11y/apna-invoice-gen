import { File, Paths } from 'expo-file-system';
import * as Sharing from 'expo-sharing';
import { Alert, Linking, Share } from 'react-native';

import { ApiError, authHeader, get } from '@/api/client';
import { API_URL } from '@/config';

/** Download an authed API file (PDF/CSV) and hand it to the share sheet. */
export async function downloadAndShare(apiPath: string, fileName: string, mimeType = 'application/pdf') {
  try {
    // "SE/26-27/0001.pdf" would be read as folders that do not exist.
    const target = new File(Paths.cache, fileName.replace(/[^A-Za-z0-9._-]+/g, '-'));
    const file = await File.downloadFileAsync(`${API_URL}${apiPath}`, target, { headers: { ...authHeader(), Accept: mimeType }, idempotent: true });
    if (await Sharing.isAvailableAsync()) {
      await Sharing.shareAsync(file.uri, { mimeType, dialogTitle: fileName, UTI: mimeType === 'application/pdf' ? 'com.adobe.pdf' : undefined });
    } else {
      Alert.alert('Saved', `${fileName} was downloaded.`);
    }
  } catch {
    // The download only says it failed; ask the server why (role, books, not found).
    const reason = await get(apiPath).then(
      () => null,
      (e) => (e instanceof ApiError ? e.message : null),
    );
    Alert.alert('Could not download', reason ?? 'The file could not be opened on this phone. Please try again.');
  }
}

/** Open a wa.me link in WhatsApp; fall back to the system share sheet. */
export async function openWhatsApp(link: string | null | undefined, fallbackText: string) {
  if (link && (await Linking.canOpenURL(link).catch(() => false))) return Linking.openURL(link);
  return Share.share({ message: fallbackText });
}

export function shareText(message: string) {
  return Share.share({ message });
}
