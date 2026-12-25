import { usePreventRemove } from 'expo-router';
import { useEffect } from 'react';
import { Alert } from 'react-native';

const open = new Set<() => void>();
/** Let every open form close without asking: what it held is saved (or kept to be sent). */
export const releaseForms = () => open.forEach((leave) => leave());

/**
 * Asks before a half-filled form is closed (Back button, swipe or the X).
 * Call the returned function just before leaving after a successful save.
 */
export function useDiscardGuard(dirty: boolean) {
  const leave = usePreventRemove(dirty, ({ repeat }) => {
    Alert.alert('Leave without saving?', 'What you have entered will be lost.', [
      { text: 'Keep editing', style: 'cancel' },
      { text: 'Leave', style: 'destructive', onPress: repeat },
    ]);
  });
  useEffect(() => {
    open.add(leave);
    return () => {
      open.delete(leave);
    };
  }, [leave]);
  return leave;
}
