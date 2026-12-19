import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createBudget, fetchBudgets } from '../store/slices/financeSlice';
import { colors, radius, spacing, typography } from '../theme';
import { EXPENSE_CATEGORIES } from '../types/finance';

type Props = NativeStackScreenProps<RootStackParamList, 'Budgets'>;

export default function BudgetScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { budgets } = useAppSelector((s) => s.finance);

  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [amount, setAmount] = useState('');
  const [category, setCategory] = useState('');

  useEffect(() => {
    dispatch(fetchBudgets('active'));
  }, [dispatch]);

  const addBudget = async () => {
    if (!title.trim() || !amount) {
      return;
    }
    await dispatch(createBudget({ title: title.trim(), budget_amount: Number(amount), category: category.trim() || undefined }));
    setTitle('');
    setAmount('');
    setCategory('');
    setShowForm(false);
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Budgets</Text>
        <View style={styles.headerSpacer} />
      </View>

      {budgets.length === 0 ? (
        <Text style={styles.empty}>No budgets yet. Set limits and track together 📊</Text>
      ) : (
        budgets.map((budget) => {
          const over = budget.percent_used >= 100;
          const warn = budget.percent_used >= 80 && !over;
          return (
            <View key={budget.id} style={styles.card}>
              <View style={styles.top}>
                <View style={styles.topText}>
                  <Text style={styles.cardTitle}>{budget.title}</Text>
                  {budget.category ? <Text style={styles.cardCategory}>{budget.category}</Text> : null}
                </View>
                <Text style={[styles.percent, over && { color: colors.danger }, warn && { color: colors.warning }]}>
                  {budget.percent_used}%
                </Text>
              </View>
              <View style={styles.track}>
                <View
                  style={[
                    styles.fill,
                    {
                      width: `${Math.min(100, budget.percent_used)}%`,
                      backgroundColor: over ? colors.danger : warn ? colors.warning : colors.accent,
                    },
                  ]}
                />
              </View>
              <Text style={styles.meta}>
                {formatMoney(budget.spent_amount)} of {formatMoney(budget.budget_amount)}
                {over ? ' · over budget!' : warn ? ' · nearly at the limit' : ''}
              </Text>
            </View>
          );
        })
      )}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New budget</Text>
          <AppTextInput value={title} onChangeText={setTitle} placeholder="Monthly food, vacation…" />
          <View style={styles.formRow}>
            <AppTextInput value={amount} onChangeText={setAmount} placeholder="Budget amount" keyboardType="numeric" />
            <AppTextInput value={category} onChangeText={setCategory} placeholder="Category (optional)" />
          </View>
          <View style={styles.catRow}>
            {EXPENSE_CATEGORIES.map((c) => (
              <Pressable key={c} onPress={() => setCategory(c)} style={[styles.catChip, category === c && styles.catChipActive]}>
                <Text style={[styles.catText, category === c && styles.catTextActive]}>{c}</Text>
              </Pressable>
            ))}
          </View>
          <AppButton title="Create budget" onPress={addBudget} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New budget" onPress={() => setShowForm(true)} variant="outline" />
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
  cardCategory: {
    color: colors.textSecondary,
    fontSize: typography.caption,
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
  },
  meta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 4,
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
  catRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginVertical: spacing.sm,
  },
  catChip: {
    paddingHorizontal: spacing.sm,
    paddingVertical: 6,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
  },
  catChipActive: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  catText: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  catTextActive: {
    color: colors.white,
  },
});
