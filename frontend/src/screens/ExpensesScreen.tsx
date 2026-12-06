import React, { useEffect, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createExpense, deleteExpense, fetchExpenses } from '../store/slices/financeSlice';
import { colors, radius, spacing, typography } from '../theme';
import { EXPENSE_CATEGORIES, EXPENSE_CATEGORY_COLORS } from '../types/finance';

type Props = NativeStackScreenProps<RootStackParamList, 'Expenses'>;

export default function ExpensesScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { expenses } = useAppSelector((s) => s.finance);

  const [category, setCategory] = useState('all');
  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [amount, setAmount] = useState('');
  const [date, setDate] = useState('');
  const [newCategory, setNewCategory] = useState('food');

  useEffect(() => {
    const today = new Date();
    const from = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-01`;
    dispatch(fetchExpenses({ from, category: category === 'all' ? undefined : category }));
  }, [dispatch, category]);

  const addExpense = async () => {
    if (!title.trim() || !amount) {
      return;
    }
    await dispatch(
      createExpense({
        title: title.trim(),
        amount: Number(amount),
        category: newCategory,
        expense_date: date.trim() || new Date().toISOString().slice(0, 10),
      }),
    );
    setTitle('');
    setAmount('');
    setDate('');
    setShowForm(false);
  };

  const remove = (expenseId: number, expenseTitle: string) => {
    Alert.alert('Delete expense?', expenseTitle, [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: () => dispatch(deleteExpense(expenseId)) },
    ]);
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Expenses</Text>
        <View style={styles.headerSpacer} />
      </View>

      <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.categories}>
        <CategoryChip label="all" active={category === 'all'} onPress={() => setCategory('all')} />
        {EXPENSE_CATEGORIES.map((c) => (
          <CategoryChip key={c} label={c} color={EXPENSE_CATEGORY_COLORS[c]} active={category === c} onPress={() => setCategory(c)} />
        ))}
      </ScrollView>

      {expenses.length === 0 ? (
        <Text style={styles.empty}>No expenses this month. Add one below 🧾</Text>
      ) : (
        expenses.map((expense) => (
          <View key={expense.id} style={styles.row}>
            <View style={[styles.catDot, { backgroundColor: EXPENSE_CATEGORY_COLORS[expense.category] ?? colors.textSecondary }]} />
            <View style={styles.body}>
              <Text style={styles.rowTitle}>{expense.title}</Text>
              <Text style={styles.rowMeta}>
                {expense.category} · {expense.expense_date}
                {expense.paid_by_name ? ` · ${expense.paid_by_name}` : ''}
                {expense.split_type !== 'single' ? ` · split ${expense.split_type}` : ''}
              </Text>
            </View>
            <Text style={styles.amount}>{expense.amount.toLocaleString()}</Text>
            <Pressable onPress={() => remove(expense.id, expense.title)} hitSlop={8}>
              <Text style={styles.deleteText}>✕</Text>
            </Pressable>
          </View>
        ))
      )}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New expense</Text>
          <AppTextInput value={title} onChangeText={setTitle} placeholder="Dinner, groceries…" />
          <View style={styles.formRow}>
            <AppTextInput value={amount} onChangeText={setAmount} placeholder="Amount" keyboardType="numeric" />
            <AppTextInput value={date} onChangeText={setDate} placeholder="Date (YYYY-MM-DD)" autoCapitalize="none" />
          </View>
          <View style={styles.catRow}>
            {EXPENSE_CATEGORIES.map((c) => (
              <Pressable
                key={c}
                onPress={() => setNewCategory(c)}
                style={[styles.catChip, newCategory === c && { borderColor: EXPENSE_CATEGORY_COLORS[c], backgroundColor: `${EXPENSE_CATEGORY_COLORS[c]}22` }]}
              >
                <Text style={styles.catChipText}>{c}</Text>
              </Pressable>
            ))}
          </View>
          <AppButton title="Add expense" onPress={addExpense} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New expense" onPress={() => setShowForm(true)} variant="outline" />
      )}
    </Screen>
  );
}

function CategoryChip({ label, color, active, onPress }: { label: string; color?: string; active: boolean; onPress: () => void }) {
  return (
    <Pressable
      onPress={onPress}
      style={[styles.filterChip, active && { borderColor: color ?? colors.accent, backgroundColor: color ? `${color}22` : colors.accentSoft }]}
    >
      <Text style={[styles.filterText, active && { color: color ?? colors.accent }]}>{label}</Text>
    </Pressable>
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
  categories: {
    gap: spacing.sm,
    paddingVertical: spacing.md,
  },
  filterChip: {
    paddingHorizontal: spacing.md,
    paddingVertical: 6,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
  },
  filterText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginVertical: spacing.lg,
  },
  row: {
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
  catDot: {
    width: 10,
    height: 10,
    borderRadius: 5,
  },
  body: {
    flex: 1,
  },
  rowTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  rowMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  amount: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '700',
  },
  deleteText: {
    color: colors.textSecondary,
    fontSize: 13,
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
  catChipText: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
});
