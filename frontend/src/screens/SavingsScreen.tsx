import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { contribute, createSavingsGoal, fetchSavings } from '../store/slices/financeSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Savings'>;

export default function SavingsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { savings } = useAppSelector((s) => s.finance);

  const [showForm, setShowForm] = useState(false);
  const [goalName, setGoalName] = useState('');
  const [targetAmount, setTargetAmount] = useState('');
  const [targetDate, setTargetDate] = useState('');
  const [contributions, setContributions] = useState<Record<number, string>>({});

  useEffect(() => {
    dispatch(fetchSavings('all'));
  }, [dispatch]);

  const addGoal = async () => {
    if (!goalName.trim() || !targetAmount) {
      return;
    }
    await dispatch(
      createSavingsGoal({
        goal_name: goalName.trim(),
        target_amount: Number(targetAmount),
        target_date: targetDate.trim() || undefined,
      }),
    );
    setGoalName('');
    setTargetAmount('');
    setTargetDate('');
    setShowForm(false);
  };

  const addContribution = async (goalId: number) => {
    const value = Number(contributions[goalId]);
    if (!value || Number.isNaN(value) || value <= 0) {
      return;
    }
    await dispatch(contribute({ id: goalId, amount: value }));
    setContributions((prev) => ({ ...prev, [goalId]: '' }));
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Savings</Text>
        <View style={styles.headerSpacer} />
      </View>

      {savings.length === 0 ? (
        <Text style={styles.empty}>No savings goals yet. Dream about your future together 🏦</Text>
      ) : (
        savings.map((goal) => (
          <View key={goal.id} style={styles.card}>
            <View style={styles.top}>
              <View style={styles.topText}>
                <Text style={styles.cardTitle}>{goal.goal_name}</Text>
                {goal.status === 'achieved' ? (
                  <Text style={styles.achievedBadge}>Achieved 🎉</Text>
                ) : null}
              </View>
              <Text style={styles.percent}>{goal.progress_percent}%</Text>
            </View>
            <View style={styles.track}>
              <View style={[styles.fill, { width: `${goal.progress_percent}%` }]} />
            </View>
            <Text style={styles.meta}>
              {formatMoney(goal.current_amount)} of {formatMoney(goal.target_amount)}
              {goal.target_date ? ` · by ${goal.target_date}` : ''}
            </Text>

            {goal.contributions.length > 0 ? (
              <View style={styles.contributions}>
                {goal.contributions.slice(0, 4).map((c) => (
                  <Text key={c.id} style={styles.contribution}>
                    +{formatMoney(c.amount)} · {c.user_name ?? 'you'} · {c.contribution_date}
                  </Text>
                ))}
              </View>
            ) : null}

            {goal.status === 'active' ? (
              <View style={styles.contributeRow}>
                <AppTextInput
                  value={contributions[goal.id] ?? ''}
                  onChangeText={(v) => setContributions((prev) => ({ ...prev, [goal.id]: v }))}
                  placeholder="Add amount"
                  keyboardType="numeric"
                  style={styles.contributeInput}
                />
                <AppButton title="Contribute" onPress={() => addContribution(goal.id)} style={styles.contributeButton} />
              </View>
            ) : null}
          </View>
        ))
      )}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New savings goal</Text>
          <AppTextInput value={goalName} onChangeText={setGoalName} placeholder="Vacation fund, house deposit…" />
          <View style={styles.formRow}>
            <AppTextInput value={targetAmount} onChangeText={setTargetAmount} placeholder="Target amount" keyboardType="numeric" />
            <AppTextInput value={targetDate} onChangeText={setTargetDate} placeholder="Target date" autoCapitalize="none" />
          </View>
          <AppButton title="Create goal" onPress={addGoal} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New goal" onPress={() => setShowForm(true)} variant="outline" />
      )}
    </Screen>
  );
}

function formatMoney(value: number): string {
  return value.toLocaleString(undefined, { maximumFractionDigits: 0 });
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
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
  },
  top: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  topText: {
    flex: 1,
  },
  cardTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  achievedBadge: {
    color: colors.success,
    fontSize: typography.caption,
    fontWeight: '700',
    marginTop: 2,
  },
  percent: {
    color: colors.accent,
    fontSize: typography.heading,
    fontWeight: '800',
  },
  track: {
    height: 10,
    borderRadius: 5,
    backgroundColor: colors.surfaceAlt,
    marginTop: spacing.sm,
    overflow: 'hidden',
  },
  fill: {
    height: '100%',
    borderRadius: 5,
    backgroundColor: colors.accent,
  },
  meta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 4,
  },
  contributions: {
    marginTop: spacing.sm,
  },
  contribution: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    paddingVertical: 1,
  },
  contributeRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  contributeInput: {
    flex: 1,
  },
  contributeButton: {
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
