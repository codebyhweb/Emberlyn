import React, { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Switch, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import MoodPicker from '../components/MoodPicker';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createCheckin, createMoodCheckin, fetchToday } from '../store/slices/wellnessSlice';
import { colors, radius, spacing, typography } from '../theme';
import { MOOD_CATALOG } from '../types/wellness';

type Props = NativeStackScreenProps<RootStackParamList, 'MoodCheckIn'>;

export default function MoodCheckInScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { todayMood } = useAppSelector((s) => s.wellness);

  const [selected, setSelected] = useState<string | null>(null);
  const [intensity, setIntensity] = useState(3);
  const [note, setNote] = useState('');
  const [privateNote, setPrivateNote] = useState(false);
  const [connection, setConnection] = useState<number | null>(null);
  const [gratitude, setGratitude] = useState('');
  const [support, setSupport] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    dispatch(fetchToday());
  }, [dispatch]);

  // Prefill when the user already checked in today.
  useEffect(() => {
    if (todayMood) {
      setSelected(todayMood.mood_type);
      setIntensity(todayMood.intensity);
      setNote(todayMood.note ?? '');
      setPrivateNote(todayMood.is_private);
    }
  }, [todayMood]);

  const selectedMeta = selected ? MOOD_CATALOG[selected as keyof typeof MOOD_CATALOG] : null;

  const submit = async () => {
    if (!selected || saving) {
      return;
    }
    setSaving(true);
    try {
      await dispatch(
        createMoodCheckin({
          mood_type: selected,
          intensity,
          note: note.trim() || undefined,
          is_private: privateNote,
        }),
      );
      if (connection || gratitude.trim() || support.trim()) {
        await dispatch(
          createCheckin({
            connection_score: connection ?? undefined,
            gratitude_note: gratitude.trim() || undefined,
            support_request: support.trim() || undefined,
            is_private: privateNote,
          }),
        );
      }
      navigation.goBack();
    } finally {
      setSaving(false);
    }
  };

  return (
    <Screen scroll keyboard>
      <Text style={styles.title}>How are you feeling today?</Text>
      <Text style={styles.subtitle}>Pick a mood, then add a note. Your partner will see it.</Text>

      <MoodPicker selected={selected} onSelect={setSelected} />

      {selectedMeta ? (
        <>
          <Text style={styles.sectionLabel}>
            Intensity — {selectedMeta.emoji} {selectedMeta.label}
          </Text>
          <View style={styles.intensityRow}>
            {[1, 2, 3, 4, 5].map((n) => (
              <Pressable
                key={n}
                onPress={() => setIntensity(n)}
                style={[
                  styles.intensityDot,
                  n <= intensity ? { backgroundColor: selectedMeta.color } : styles.intensityDotOff,
                ]}
              >
                <Text style={[styles.intensityNumber, n <= intensity && { color: colors.white }]}>{n}</Text>
              </Pressable>
            ))}
          </View>

          <AppTextInput
            label="What made you feel this way? (optional)"
            value={note}
            onChangeText={setNote}
            placeholder="Had a great date today ❤️"
            multiline
            maxLength={1000}
            style={styles.noteInput}
          />

          <View style={styles.switchRow}>
            <View style={styles.switchText}>
              <Text style={styles.switchLabel}>Keep my note private</Text>
              <Text style={styles.switchHint}>Your partner sees the mood, not the note</Text>
            </View>
            <Switch value={privateNote} onValueChange={setPrivateNote} trackColor={{ true: colors.accent }} thumbColor={colors.white} />
          </View>

          <Text style={styles.sectionLabel}>How connected do you feel today? (optional)</Text>
          <View style={styles.connectionRow}>
            {Array.from({ length: 10 }, (_, i) => i + 1).map((n) => (
              <Pressable
                key={n}
                onPress={() => setConnection(n)}
                style={[styles.connectionChip, connection === n && styles.connectionChipActive]}
              >
                <Text style={[styles.connectionText, connection === n && styles.connectionTextActive]}>{n}</Text>
              </Pressable>
            ))}
          </View>

          <AppTextInput
            label="What are you grateful for today?"
            value={gratitude}
            onChangeText={setGratitude}
            placeholder="This morning's coffee, your smile…"
            maxLength={1000}
          />
          <AppTextInput
            label="What can your partner do for you today?"
            value={support}
            onChangeText={setSupport}
            placeholder="A hug after work, a funny video…"
            maxLength={1000}
          />
        </>
      ) : (
        <Text style={styles.hint}>Select a mood above to continue.</Text>
      )}

      <AppButton title="Save check-in" onPress={submit} loading={saving} disabled={!selected} />
      <AppButton title="Cancel" onPress={() => navigation.goBack()} variant="ghost" disabled={saving} />
    </Screen>
  );
}

const styles = StyleSheet.create({
  title: {
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    marginTop: spacing.lg,
  },
  subtitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.xs,
    marginBottom: spacing.lg,
  },
  sectionLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  intensityRow: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  intensityDot: {
    width: 52,
    height: 52,
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
  },
  intensityDotOff: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
  },
  intensityNumber: {
    color: colors.textSecondary,
    fontSize: 16,
    fontWeight: '700',
  },
  noteInput: {
    minHeight: 80,
    textAlignVertical: 'top',
  },
  switchRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginTop: spacing.sm,
  },
  switchText: {
    flex: 1,
  },
  switchLabel: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  switchHint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  connectionRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
  connectionChip: {
    width: 40,
    height: 40,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    alignItems: 'center',
    justifyContent: 'center',
  },
  connectionChipActive: {
    borderColor: colors.accent,
    backgroundColor: colors.accent,
  },
  connectionText: {
    color: colors.textSecondary,
    fontSize: 14,
    fontWeight: '700',
  },
  connectionTextActive: {
    color: colors.white,
  },
  hint: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginVertical: spacing.md,
  },
});
