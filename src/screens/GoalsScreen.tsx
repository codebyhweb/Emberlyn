import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createGoal, fetchGoals, goalProgress } from '../store/slices/plannerSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Goals'>;

export default function GoalsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { goals } = useAppSelector((s) => s.planner);

  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [targetValue, setTargetValue] = useState('');
  const [targetDate, setTargetDate] = useState('');
  const [category, setCategory] = useState('');
  const [milestones, setMilestones] = useState('');
  const [progressInput, setProgressInput] = useState<Record<number, string>>({});

  useEffect(() => {
    dispatch(fetchGoals('active'));
  }, [dispatch]);

  const addGoal = async () => {
    if (!title.trim()) {
      return;
    }
    const milestoneList = milestones
      .split('\n')
      .map((m) => m.trim())
      .filter(Boolean)
      .map((m) => ({ title: m }));
    await dispatch(
      createGoal({
        title: title.trim(),
        target_value: targetValue.trim() ? Number(targetValue.trim()) : undefined,
        target_date: targetDate.trim() || undefined,
        category: category.trim() || undefined,
        milestones: milestoneList,
      }),
    );
    setTitle('');
    setTargetValue('');
    setTargetDate('');
    setCategory('');
    setMilestones('');
    setShowForm(false);
  };

  const updateProgress = async (goalId: number) => {
    const value = Number(progressInput[goalId]);
    if (Number.isNaN(value)) {
      return;
    }
    await dispatch(goalProgress({ id: goalId, currentValue: value }));
    setProgressInput((prev) => ({ ...prev, [goalId]: '' }));
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Goals</Text>
        <View style={styles.headerSpacer} />
      </View>

      {goals.length === 0 ? (
        <Text style={styles.empty}>No active goals. Dream together 🎯</Text>
      ) : (
        goals.map((goal) => (
          <View key={goal.id} style={styles.goalCard}>
            <View style={styles.goalTop}>
              <Text style={styles.goalTitle}>{goal.title}</Text>
              <Text style={styles.goalPct}>{goal.progress_percent}%</Text>
            </View>
            {goal.category ? <Text style={styles.goalCategory}>{goal.category}</Text> : null}
            <View style={styles.progressTrack}>
              <View style={[styles.progressFill, { width: `${goal.progress_percent}%` }]} />
            </View>
            <Text style={styles.goalMeta}>
              {goal.current_value.toLocaleString()} / {goal.target_value != null ? goal.target_value.toLocaleString() : '∞'}
              {goal.target_date ? ` · by ${goal.target_date}` : ''}
            </Text>

            {goal.milestones.length > 0 ? (
              <View style={styles.milestones}>
                {goal.milestones.map((ms) => (
                  <View key={ms.id} style={styles.milestoneRow}>
                    <Text style={[styles.milestoneDot, ms.completed && styles.milestoneDone]}>
                      {ms.completed ? '✓' : '○'}
                    </Text>
                    <Text style={[styles.milestoneTitle, ms.completed && styles.milestoneTitleDone]}>{ms.title}</Text>
                  </View>
                ))}
              </View>
            ) : null}

            <View style={styles.progressRow}>
              <AppTextInput
                value={progressInput[goal.id] ?? ''}
                onChangeText={(v) => setProgressInput((prev) => ({ ...prev, [goal.id]: v }))}
                placeholder="Update value"
                keyboardType="numeric"
                style={styles.progressInput}
              />
              <AppButton title="Update" onPress={() => updateProgress(goal.id)} style={styles.progressButton} />
            </View>
          </View>
        ))
      )}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New goal</Text>
          <AppTextInput value={title} onChangeText={setTitle} placeholder="Save for a trip to Paris…" />
          <View style={styles.formRow}>
            <AppTextInput value={targetValue} onChangeText={setTargetValue} placeholder="Target value" keyboardType="numeric" />
            <AppTextInput value={targetDate} onChangeText={setTargetDate} placeholder="Target date" autoCapitalize="none" />
          </View>
          <AppTextInput value={category} onChangeText={setCategory} placeholder="Category (travel, home…)" />
          <AppTextInput value={milestones} onChangeText={setMilestones} placeholder={'Milestones (one per line)'} multiline />
          <AppButton title="Create goal" onPress={addGoal} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New goal" onPress={() => setShowForm(true)} variant="outline" />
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
  goalCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
  },
  goalTop: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  goalTitle: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  goalPct: {
    color: colors.accent,
    fontSize: typography.heading,
    fontWeight: '800',
  },
  goalCategory: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  progressTrack: {
    height: 10,
    borderRadius: 5,
    backgroundColor: colors.surfaceAlt,
    marginTop: spacing.sm,
    overflow: 'hidden',
  },
  progressFill: {
    height: '100%',
    borderRadius: 5,
    backgroundColor: colors.accent,
  },
  goalMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 4,
  },
  milestones: {
    marginTop: spacing.sm,
  },
  milestoneRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingVertical: 2,
  },
  milestoneDot: {
    color: colors.textSecondary,
    fontSize: 15,
  },
  milestoneDone: {
    color: colors.accent,
  },
  milestoneTitle: {
    color: colors.textPrimary,
    fontSize: typography.caption,
  },
  milestoneTitleDone: {
    color: colors.textSecondary,
    textDecorationLine: 'line-through',
  },
  progressRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  progressInput: {
    flex: 1,
  },
  progressButton: {
    minHeight: 48,
    marginVertical: spacing.sm,
    paddingHorizontal: spacing.md,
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
  formRow: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
});
