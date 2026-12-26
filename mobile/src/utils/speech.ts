import { requireOptionalNativeModule } from 'expo';
import { useCallback, useEffect, useRef, useState } from 'react';

type Speech = typeof import('expo-speech-recognition');

/**
 * The phone's own speech recognition. Null where the installed app was built
 * without it, so an older build shows the typing box instead of crashing.
 */
// eslint-disable-next-line @typescript-eslint/no-require-imports
const native = requireOptionalNativeModule('ExpoSpeechRecognition') ? (require('expo-speech-recognition') as Speech).ExpoSpeechRecognitionModule : null;

const WRONG: Record<string, string> = {
  'not-allowed': 'The microphone is not allowed for Apna Invoice. Allow it in the phone settings, or type the sentence.',
  'service-not-allowed': 'This phone’s speech service is turned off. Type the sentence instead.',
  'audio-capture': 'The microphone could not be used. Another app may be using it. Try again, or type the sentence.',
  interrupted: 'Listening was interrupted. Tap the microphone and speak again.',
  network: 'The phone’s speech service needs the internet. Check the connection, or type the sentence.',
  'no-speech': 'Nothing was heard. Tap the microphone and speak again.',
  'speech-timeout': 'Nothing was heard. Tap the microphone and speak again.',
  'language-not-supported': 'This phone cannot listen in Indian English. Type the sentence instead.',
  busy: 'The phone is still finishing the last listening. Wait a moment and try again.',
};
/** Nobody speaks one bill for longer; an open microphone must not be forgotten. */
const LONGEST_MS = 30_000;

function available() {
  try {
    return !!native?.isRecognitionAvailable();
  } catch {
    return false;
  }
}

/**
 * Listens for one sentence. `onWords` gets the words as they are heard;
 * `onDone` gets the final sentence and the phone's other guesses at it.
 */
export function useListening({ onWords, onDone }: { onWords: (text: string) => void; onDone: (text: string, guesses: string[]) => void }) {
  const [canListen] = useState(available);
  const [listening, setListening] = useState(false);
  const [error, setError] = useState('');
  /** Refused for good: only the phone's settings can allow it now. */
  const [blocked, setBlocked] = useState(false);
  const heard = useRef<string[]>([]);
  const failed = useRef(false);
  const mine = useRef(false);
  const calls = useRef({ onWords, onDone });
  useEffect(() => {
    calls.current = { onWords, onDone };
  });

  useEffect(() => {
    if (!native) return;
    const subs = [
      native.addListener('result', (e) => {
        if (!mine.current) return;
        const said = e.results.map((r) => r.transcript.replace(/\s+/g, ' ').trim()).filter(Boolean);
        if (!said.length) return;
        heard.current = said;
        calls.current.onWords(said[0]);
      }),
      native.addListener('error', (e) => {
        if (!mine.current || e.error === 'aborted') return;
        // Silence after a sentence is only its end.
        if ((e.error === 'no-speech' || e.error === 'speech-timeout') && heard.current.length) return;
        failed.current = true;
        setError(WRONG[e.error] ?? 'Listening stopped. Tap the microphone and try again, or type the sentence.');
      }),
      native.addListener('end', () => {
        if (!mine.current) return;
        mine.current = false;
        setListening(false);
        const [first, ...rest] = heard.current;
        if (first) calls.current.onDone(first, [...new Set(rest)].filter((g) => g !== first).slice(0, 4));
        else if (!failed.current) setError(WRONG['no-speech']);
      }),
    ];
    return () => {
      subs.forEach((s) => s.remove());
      // The screen is closing: the microphone goes off with it.
      if (mine.current) native.abort();
      mine.current = false;
    };
  }, []);

  useEffect(() => {
    if (!listening) return;
    const t = setTimeout(() => native?.stop(), LONGEST_MS);
    return () => clearTimeout(t);
  }, [listening]);

  const start = useCallback(async () => {
    if (!native || mine.current) return;
    setError('');
    setBlocked(false);
    mine.current = true;
    try {
      const allowed = await native.requestPermissionsAsync();
      if (!mine.current) return; // closed while the phone was asking
      if (!allowed.granted) {
        mine.current = false;
        setBlocked(!allowed.canAskAgain);
        setError(allowed.canAskAgain ? 'Speaking needs the microphone. Allow it when the phone asks, or type the sentence.' : WRONG['not-allowed']);
        return;
      }
      heard.current = [];
      failed.current = false;
      native.start({
        lang: 'en-IN',
        interimResults: true,
        maxAlternatives: 4,
        // One sentence. Two and a half quiet seconds end it, so a pause to think does not.
        continuous: false,
        androidIntentOptions: { EXTRA_SPEECH_INPUT_COMPLETE_SILENCE_LENGTH_MILLIS: 2500, EXTRA_SPEECH_INPUT_POSSIBLY_COMPLETE_SILENCE_LENGTH_MILLIS: 2500 },
        iosTaskHint: 'dictation',
      });
      setListening(true);
    } catch {
      mine.current = false;
      setListening(false);
      setError('Listening could not start. Type the sentence instead.');
    }
  }, []);

  const stop = useCallback(() => native?.stop(), []);
  const clearError = useCallback(() => setError(''), []);
  return { canListen, listening, error, blocked, start, stop, clearError };
}
