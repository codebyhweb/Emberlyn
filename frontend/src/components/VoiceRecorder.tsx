import React, { useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { AudioModule, RecordingPresets, useAudioRecorder } from 'expo-audio';
import { colors, radius, spacing } from '../theme';

interface VoiceRecorderProps {
  onFinished: (uri: string, durationMs: number) => void;
  onCancel: () => void;
}

export default function VoiceRecorder({ onFinished, onCancel }: VoiceRecorderProps) {
  const recorder = useAudioRecorder(RecordingPresets.HIGH_QUALITY);
  const [recording, setRecording] = useState(false);
  const [seconds, setSeconds] = useState(0);
  const [permissionGranted, setPermissionGranted] = useState(false);
  const startTime = useRef(0);

  useEffect(() => {
    AudioModule.requestRecordingPermissionsAsync().then((result) => {
      setPermissionGranted(result.granted);
    });
  }, []);

  useEffect(() => {
    if (!recording) {
      return;
    }
    const id = setInterval(() => {
      setSeconds(Math.floor((Date.now() - startTime.current) / 1000));
    }, 500);
    return () => clearInterval(id);
  }, [recording]);

  const start = async () => {
    if (!permissionGranted) {
      const result = await AudioModule.requestRecordingPermissionsAsync();
      setPermissionGranted(result.granted);
      if (!result.granted) {
        return;
      }
    }
    await recorder.prepareToRecordAsync();
    startTime.current = Date.now();
    setSeconds(0);
    recorder.record();
    setRecording(true);
  };

  const stop = async () => {
    if (!recording) {
      return;
    }
    await recorder.stop();
    setRecording(false);
    const durationMs = Date.now() - startTime.current;
    if (recorder.uri) {
      onFinished(recorder.uri, durationMs);
    } else {
      onCancel();
    }
  };

  return (
    <View style={styles.row}>
      <Pressable
        onPress={recording ? stop : start}
        style={[styles.button, recording ? styles.buttonStop : styles.buttonRecord]}
      >
        <Text style={styles.buttonText}>{recording ? '■' : '●'}</Text>
      </Pressable>
      <Text style={styles.status}>
        {recording ? `${seconds}s — tap to finish` : 'Record a voice note'}
      </Text>
      <Pressable onPress={onCancel} style={styles.cancel} hitSlop={8}>
        <Text style={styles.cancelText}>✕</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    backgroundColor: colors.background,
    borderTopWidth: 1,
    borderTopColor: colors.border,
    gap: spacing.md,
  },
  button: {
    width: 44,
    height: 44,
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
  },
  buttonRecord: {
    backgroundColor: colors.danger,
  },
  buttonStop: {
    backgroundColor: colors.surfaceAlt,
  },
  buttonText: {
    color: colors.white,
    fontSize: 18,
    fontWeight: '700',
  },
  status: {
    flex: 1,
    color: colors.textSecondary,
    fontSize: 14,
  },
  cancel: {
    width: 32,
    height: 32,
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.surface,
  },
  cancelText: {
    color: colors.textSecondary,
    fontSize: 14,
  },
});
