import React, { useEffect } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import BarChart from '../components/charts/BarChart';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchAnalyticsOverview, fetchAnalyticsUsage } from '../store/slices/monetizationSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Analytics'>;

const FEATURE_META: { key: keyof NonNullable<import('../types/monetization').AnalyticsOverview>; label: string; icon: string }[] = [
  { key: 'messages', label: 'Messages', icon: '💬' },
  { key: 'memories', label: 'Memories', icon: '📸' },
  { key: 'moods', label: 'Mood check-ins', icon: '💚' },
  { key: 'tasks', label: 'Tasks', icon: '✅' },
  { key: 'expenses', label: 'Expenses', icon: '💸' },
  { key: 'ai_messages', label: 'AI chats', icon: '🤖' },
  { key: 'vault_items', label: 'Vault items', icon: '🔐' },
];

export default function AnalyticsDashboardScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { analyticsOverview, analyticsUsage } = useAppSelector((s) => s.monetization);

  useEffect(() => {
    dispatch(fetchAnalyticsOverview());
    dispatch(fetchAnalyticsUsage(14));
  }, [dispatch]);

  const usageEntries = Object.entries(analyticsUsage?.usage ?? {}).sort((a, b) => b[1] - a[1]).slice(0, 6);

  return (
    <Screen scroll>
      <Text style={styles.title}>Your Analytics</Text>
      <Text style={styles.subtitle}>A snapshot of your life together — last {analyticsOverview?.period_days ?? 30} days.</Text>

      {/* Activity grid */}
      <View style={styles.grid}>
        {FEATURE_META.map((meta) => {
          const value = analyticsOverview?.[meta.key];
          return (
            <View key={meta.key} style={styles.card}>
              <Text style={styles.icon}>{meta.icon}</Text>
              <Text style={styles.value}>{typeof value === 'number' ? value : 0}</Text>
              <Text style={styles.label}>{meta.label}</Text>
            </View>
          );
        })}
      </View>

      {/* Usage chart */}
      <Text style={styles.sectionTitle}>Feature activity (14 days)</Text>
      {usageEntries.length === 0 ? (
        <Text style={styles.empty}>No tracked activity yet — use the app and watch this grow.</Text>
      ) : (
        <View style={styles.chartCard}>
          <BarChart
            data={usageEntries.map(([label, value]) => ({
              label: label.replace(/_/g, ' '),
              value,
            }))}
          />
        </View>
      )}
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
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    marginTop: spacing.lg,
  },
  card: {
    width: '31%',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  icon: {
    fontSize: 20,
  },
  value: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '800',
    marginTop: spacing.xs,
  },
  label: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
    textAlign: 'center',
  },
  chartCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    borderWidth: 1,
    borderColor: colors.border,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
});
