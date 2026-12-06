import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import BarChart from '../components/charts/BarChart';
import MoodPieChart from '../components/charts/MoodPieChart';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchReport, fetchTrends } from '../store/slices/financeSlice';
import { colors, radius, spacing, typography } from '../theme';
import { EXPENSE_CATEGORY_COLORS, Budget } from '../types/finance';

type Props = NativeStackScreenProps<RootStackParamList, 'FinanceReports'>;

interface ReportView {
  total_spent?: number;
  savings_added?: number;
  savings_growth?: number;
  total_saved?: number;
  category_breakdown?: { category: string; amount: number; percent: number }[];
  top_categories?: { category: string; amount: number; percent: number }[];
  budget_performance?: Budget[];
  monthly_spending?: { month: string; amount: number }[];
  goals_achieved?: number;
  expenses_count?: number;
  avg_daily_spend?: number;
  bills_paid_count?: number;
  top_category?: string | null;
}

const TABS = ['weekly', 'monthly', 'yearly'] as const;

export default function FinanceReportsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { report, trends } = useAppSelector((s) => s.finance);
  const [tab, setTab] = useState<'weekly' | 'monthly' | 'yearly'>('monthly');

  useEffect(() => {
    dispatch(fetchReport(tab));
    if (tab === 'yearly') {
      dispatch(fetchTrends({ period: 'monthly', months: 12 }));
    } else {
      dispatch(fetchTrends({ period: 'daily' }));
    }
  }, [dispatch, tab]);

  const data = (report?.data ?? {}) as ReportView;
  const breakdown = data.category_breakdown ?? data.top_categories ?? [];

  const pieSlices = breakdown.map((c) => ({
    label: c.category,
    value: c.amount,
    color: EXPENSE_CATEGORY_COLORS[c.category] ?? '#64748B',
  }));

  const trendData = (trends?.series ?? []).map((s) => ({ label: s.label, value: s.amount }));

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Reports</Text>
        <View style={styles.headerSpacer} />
      </View>

      <View style={styles.tabs}>
        {TABS.map((t) => (
          <Pressable key={t} onPress={() => setTab(t)} style={[styles.tab, tab === t && styles.tabActive]}>
            <Text style={[styles.tabText, tab === t && styles.tabTextActive]}>{t}</Text>
          </Pressable>
        ))}
      </View>

      <Text style={styles.period}>{report?.report_period ?? ''}</Text>

      {/* Summary cards */}
      <View style={styles.summaryRow}>
        <SummaryCard label="Total spent" value={formatMoney(data.total_spent ?? 0)} />
        <SummaryCard label="Saved" value={formatMoney((data.savings_added ?? data.savings_growth ?? data.total_saved) ?? 0)} />
        <SummaryCard label="Expenses" value={String(data.expenses_count ?? 0)} />
      </View>

      {/* Spending trend */}
      {trendData.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>{tab === 'yearly' ? 'Monthly spending' : 'Daily spending'}</Text>
          <View style={styles.card}>
            <BarChart data={trendData} />
          </View>
        </>
      ) : null}

      {/* Category breakdown */}
      {pieSlices.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Top categories</Text>
          <View style={styles.card}>
            <MoodPieChart slices={pieSlices} />
          </View>
        </>
      ) : null}

      {/* Budget performance */}
      {data.budget_performance && data.budget_performance.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Budget performance</Text>
          {data.budget_performance.map((budget) => (
            <View key={budget.id} style={styles.budgetRow}>
              <View style={styles.budgetTop}>
                <Text style={styles.budgetTitle} numberOfLines={1}>
                  {budget.title}
                </Text>
                <Text style={styles.budgetPct}>{budget.percent_used}%</Text>
              </View>
              <View style={styles.track}>
                <View style={[styles.fill, { width: `${Math.min(100, budget.percent_used)}%` }]} />
              </View>
            </View>
          ))}
        </>
      ) : null}

      {/* Yearly extras */}
      {tab === 'yearly' ? (
        <View style={styles.summaryRow}>
          <SummaryCard label="Goals achieved" value={String(data.goals_achieved ?? 0)} />
          <SummaryCard label="Bills paid" value={String(data.bills_paid_count ?? 0)} />
          <SummaryCard label="Avg / day" value={formatMoney(data.avg_daily_spend ?? 0)} />
        </View>
      ) : null}
    </Screen>
  );
}

function SummaryCard({ label, value }: { label: string; value: string }) {
  return (
    <View style={styles.summaryCard}>
      <Text style={styles.summaryValue}>{value}</Text>
      <Text style={styles.summaryLabel}>{label}</Text>
    </View>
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
  tabs: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginVertical: spacing.md,
  },
  tab: {
    flex: 1,
    paddingVertical: 8,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    alignItems: 'center',
  },
  tabActive: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  tabText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  tabTextActive: {
    color: colors.white,
  },
  period: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
    marginBottom: spacing.sm,
  },
  summaryRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginBottom: spacing.sm,
  },
  summaryCard: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    alignItems: 'center',
  },
  summaryValue: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '800',
  },
  summaryLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    textAlign: 'center',
    marginTop: 2,
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
  },
  budgetRow: {
    marginBottom: spacing.sm,
  },
  budgetTop: {
    flexDirection: 'row',
    justifyContent: 'space-between',
  },
  budgetTitle: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  budgetPct: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  track: {
    height: 8,
    borderRadius: 4,
    backgroundColor: colors.surfaceAlt,
    marginTop: 4,
    overflow: 'hidden',
  },
  fill: {
    height: '100%',
    borderRadius: 4,
    backgroundColor: colors.accent,
  },
});
