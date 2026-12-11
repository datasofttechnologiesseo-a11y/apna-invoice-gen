import { Alert, Linking } from 'react-native';

// Apna Invoice support on WhatsApp (same number as config/seo.php contact.whatsapp_digits).
const SUPPORT_WHATSAPP = '917428693901';

/**
 * SMS is kept for the Premium plan: sending SMS from software needs DLT
 * registration and a paid gateway. Tapping SMS shows this message, with a way
 * to ask about Premium on WhatsApp. No price: none has been announced.
 */
export function showSmsPremium(): void {
  const text = encodeURIComponent('Hi, I would like to send bills by SMS. Please tell me about the Apna Invoice Premium plan.');
  Alert.alert(
    'SMS is part of the Premium plan',
    'With Premium you can send bills and payment reminders to your customers by SMS from Apna Invoice. Premium is coming soon.\n\nUntil then, share on WhatsApp or by email. Both are in your plan today.',
    [
      { text: 'Close', style: 'cancel' },
      { text: 'Ask about Premium', onPress: () => Linking.openURL(`https://wa.me/${SUPPORT_WHATSAPP}?text=${text}`) },
    ],
  );
}
