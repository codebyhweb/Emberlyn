// Ambient typing for `process.env.EXPO_PUBLIC_*`. Expo inlines EXPO_PUBLIC_
// variables at build time; this ambient declaration keeps the TypeScript
// language server happy even before Expo generates its own expo-env.d.ts.
declare global {
  // eslint-disable-next-line no-var
  var process: {
    env: {
      EXPO_PUBLIC_API_URL?: string;
      [key: string]: string | undefined;
    };
  };
}

// EXPO_PUBLIC_ env vars are inlined by Expo at build time.
// Default targets a physical device on the same LAN as the dev machine.
// Android emulator alternative: http://10.0.2.2:7000
// You can override at build/start time with: EXPO_PUBLIC_API_URL=http://<host-ip>:7000
// prettier-ignore
export const API_BASE_URL: string =
  process.env.EXPO_PUBLIC_API_URL ?? 'http://10.77.134.67:7000';
