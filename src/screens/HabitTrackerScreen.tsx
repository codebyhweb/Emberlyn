import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createHabit, fetchHabits, logHabit } from '../store/slices/plannerSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Habits'>;

const FREQUENCIES = ['daily', 'weekly', 'weekdays', 'weekends', 'monthly'];

export default function HabitTrackerScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { habits } = useAppSelector((s) => s.planner);

  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [icon, setIcon] = useState('🔁');
  const [frequency, setFrequency] = useState('daily');

  useEffect(() => {
    dispatch(fetchHabits());
  }, [dispatch]);

  const addHabit = async () => {
    if (!title.trim()) {
      return;
    }
    await dispatch(createHabit({ title: title.trim(), icon, frequency }));
    setTitle('');
    setShowForm(false);
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Habits</Text>
        <View style={styles.headerSpacer} />
      </View>

      {habits.length === 0 ? (
        <Text style={styles.empty}>No habits yet. Build routines together 🔁</Text>
      ) : (
        habits.map((habit) => (
          <View key={habit.id} style={styles.habitRow}>
            <Pressable
              onPress={() => dispatch(logHabit({ id: habit.id, completed: !habit.stats.today_completed }))}
              style={[styles.checkbox, habit.stats.today_completed && styles.checkboxOn]}
            >
              {habit.stats.today_completed ? <Text style={styles.checkboxCheck}>✓</Text> : null}
            </Pressable>
            <Text style={styles.habitIcon}>{habit.icon ?? '🔁'}</Text>
            <View style={styles.habitBody}>
              <Text style={styles.habitTitle}>{habit.title}</Text>
              <Text style={styles.habitMeta}>
                {habit.frequency} · 🔥 {habit.stats.current_streak} day{habit.stats.current_streak === 1 ? '' : 's'} · {habit.stats.total_completions} total
              </Text>
            </View>
          </View>
        ))
      )}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New habit</Text>
          <AppTextInput value={title} onChangeText={setTitle} placeholder="Read together, exercise…" />
          <AppTextInput value={icon} onChangeText={setIcon} placeholder="Emoji (e.g. 📚)" />
          <View style={styles.frequencyRow}>
            {FREQUENCIES.map((f) => (
              <Pressable
                key={f}
                onPress={() => setFrequency(f)}
                style={[styles.frequencyChip, frequency === f && styles.frequencyChipActive]}
              >
                <Text style={[styles.frequencyText, frequency === f && styles.frequencyTextActive]}>{f}</Text>
              </Pressable>
            ))}
          </View>
          <AppButton title="Create habit" onPress={addHabit} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New habit" onPress={() => setShowForm(true)} variant="outline" />
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.sm,
  },
  back: {
    width: 40,
    height: 40,
    alignItems: 'center',
    justifyContent: 'center',
  },
  backText: {
    color: colors.accent,
    fontSize: 34,
    fontWeight: '300',
    marginTop: -4,
  },
  title: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    textAlign: 'center',
  },
  headerSpacer: {
    width: 40,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginVertical: spacing.lg,
  },
  habitRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
    gap: spacing.md,
  },
  checkbox: {
    width: 26,
    height: 26,
    borderRadius: 13,
    borderWidth: 2,
    borderColor: colors.accent,
    alignItems: 'center',
    justifyContent: 'center',
  },
  checkboxOn: {
    backgroundColor: colors.accent,
  },
  checkboxCheck: {
    color: colors.white,
    fontSize: 14,
    fontWeight: '800',
  },
  habitIcon: {
    fontSize: 22,
  },
  habitBody: {
    flex: 1,
  },
  habitTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  habitMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  form: {
    marginTop: spacing.lg,
  },
  sectionLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginBottom: spacing.xs,
  },
  frequencyRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginVertical: spacing.sm,
  },
  frequencyChip: {
    paddingHorizontal: spacing.md,
    paddingVertical: 6,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
  },
  frequencyChipActive: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  frequencyText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  frequencyTextActive: {
    color: colors.white,
  },
});
