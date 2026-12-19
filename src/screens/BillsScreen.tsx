import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createBill, fetchBills, payBill } from '../store/slices/financeSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Bills'>;

export default function BillsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { bills } = useAppSelector((s) => s.finance);

  const [showForm, setShowForm] = useState(false);
  const [billName, setBillName] = useState('');
  const [amount, setAmount] = useState('');
  const [dueDate, setDueDate] = useState('');
  const [frequency, setFrequency] = useState('monthly');

  useEffect(() => {
    dispatch(fetchBills());
  }, [dispatch]);

  const addBill = async () => {
    if (!billName.trim() || !amount || !dueDate) {
      return;
    }
    await dispatch(createBill({ bill_name: billName.trim(), amount: Number(amount), due_date: dueDate.trim(), frequency }));
    setBillName('');
    setAmount('');
    setDueDate('');
    setShowForm(false);
  };

  const overdue = bills.filter((b) => b.status === 'overdue');
  const due = bills.filter((b) => b.status === 'due');
  const paid = bills.filter((b) => b.status === 'paid');

  const renderBill = (bill: typeof bills[number]) => (
    <View key={bill.id} style={styles.billRow}>
      <View style={styles.billBody}>
        <Text style={styles.billName}>{bill.bill_name}</Text>
        <Text style={styles.billMeta}>
          due {bill.due_date} · {bill.frequency}
          {bill.status === 'overdue' ? ' · OVERDUE' : ''}
        </Text>
      </View>
      <Text style={styles.billAmount}>{formatMoney(bill.amount)}</Text>
      {bill.status !== 'paid' ? (
        <Pressable onPress={() => dispatch(payBill(bill.id))} style={styles.payButton}>
          <Text style={styles.payText}>Pay</Text>
        </Pressable>
      ) : (
        <Text style={styles.paidText}>✓ Paid</Text>
      )}
    </View>
  );

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Bills</Text>
        <View style={styles.headerSpacer} />
      </View>

      {overdue.length > 0 ? (
        <>
          <Text style={[styles.sectionTitle, styles.overdueTitle]}>Overdue</Text>
          {overdue.map(renderBill)}
        </>
      ) : null}
      {due.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Upcoming</Text>
          {due.map(renderBill)}
        </>
      ) : null}
      {paid.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Paid</Text>
          {paid.map(renderBill)}
        </>
      ) : null}
      {bills.length === 0 ? <Text style={styles.empty}>No bills yet. Track recurring payments here 🧾</Text> : null}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New bill</Text>
          <AppTextInput value={billName} onChangeText={setBillName} placeholder="Netflix, rent, internet…" />
          <View style={styles.formRow}>
            <AppTextInput value={amount} onChangeText={setAmount} placeholder="Amount" keyboardType="numeric" />
            <AppTextInput value={dueDate} onChangeText={setDueDate} placeholder="Due (YYYY-MM-DD)" autoCapitalize="none" />
          </View>
          <View style={styles.freqRow}>
            {['weekly', 'monthly', 'yearly'].map((f) => (
              <Pressable key={f} onPress={() => setFrequency(f)} style={[styles.freqChip, frequency === f && styles.freqChipActive]}>
                <Text style={[styles.freqText, frequency === f && styles.freqTextActive]}>{f}</Text>
              </Pressable>
            ))}
          </View>
          <AppButton title="Add bill" onPress={addBill} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New bill" onPress={() => setShowForm(true)} variant="outline" />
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
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  overdueTitle: {
    color: colors.danger,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginVertical: spacing.lg,
  },
  billRow: {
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
  billBody: {
    flex: 1,
  },
  billName: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  billMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  billAmount: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '700',
  },
  payButton: {
    backgroundColor: colors.accent,
    borderRadius: radius.md,
    paddingHorizontal: spacing.md,
    paddingVertical: 8,
  },
  payText: {
    color: colors.white,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  paidText: {
    color: colors.success,
    fontSize: typography.caption,
    fontWeight: '700',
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
  freqRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginVertical: spacing.sm,
  },
  freqChip: {
    paddingHorizontal: spacing.md,
    paddingVertical: 6,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
  },
  freqChipActive: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  freqText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  freqTextActive: {
    color: colors.white,
  },
});
