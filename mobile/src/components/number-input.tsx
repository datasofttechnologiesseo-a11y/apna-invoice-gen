import { useState } from 'react';
import { TextInput, TextInputProps } from 'react-native';

/** "1,250.505" → "1250.50": digits, one point, and no more decimals than the server takes. */
export function cleanNumber(text: string, decimals: number): string {
  const [whole = '', ...rest] = text.replace(/[^\d.]/g, '').split('.');
  return rest.length ? `${whole}.${rest.join('').slice(0, decimals)}` : whole;
}

const toNumber = (text: string) => Number(text) || 0;

/**
 * A number box that keeps what is being typed. Showing the number itself drops
 * the point the moment it is typed, so "99.50" became 9950.
 */
export function NumberInput({ value, onChange, decimals = 2, ...rest }: Omit<TextInputProps, 'value' | 'onChange' | 'onChangeText' | 'keyboardType'> & { value: number; onChange: (n: number) => void; decimals?: number }) {
  const [text, setText] = useState(value ? String(value) : '');
  // Changed from outside (the +/− buttons, another line removed): show that value.
  const shown = toNumber(text) === value ? text : value ? String(value) : '';
  return (
    <TextInput
      {...rest}
      value={shown}
      keyboardType="decimal-pad"
      selectTextOnFocus
      onChangeText={(t) => {
        const clean = cleanNumber(t, decimals);
        setText(clean);
        onChange(toNumber(clean));
      }}
    />
  );
}
