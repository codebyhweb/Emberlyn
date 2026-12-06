import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchAIAnalytics, refreshInsights } from '../store/slices/aiSlice';
import { colors, radius, spacing, typography } from '../theme';
import { AI_INSIGHT_ICONS } from '../types/ai';

type Props = NativeStackScreenProps<RootStackParamList, 'AIInsights'>;

const TYPE_FILTERS = ['all', 'emotion', 'communication', 'memory', 'planner', 'finance'] as const;

export default function AIInsightsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { insights, recommendations, usage, loading } = useAppSelector((s) => s.ai);
  const [filter, setFilter] = useState<string>('all');
  const [refreshing, setRefreshing] = useState(false);

  useEffect(() => {
    dispatch(fetchAIAnalytics());
  }, [dispatch]);

  const visible = filter === 'all' ? insights : insights.filter((i) => i.insight_type === filter);

  const handleRefresh = async () => {
    setRefreshing(true);
    await dispatch(refreshInsights());
    setRefreshing(false);
  };

  return (
    <Screen scroll>
      <Text style={styles.title}>Relationship Intelligence</Text>
      <Text style={styles.subtitle}>Signals from your life together — updated from real data.</Text>

      {/* Filter chips */}
      <View style={styles.filters}>
        {TYPE_FILTERS.map((type) => (
          <Pressable
            key={type}
            style={[styles.chip, filter === type && styles.chipActive]}
            onPress={() => setFilter(type)}
          >
            <Text style={[styles.chipText, filter === type && styles.chipTextActive]}>{type}</Text>
          </Pressable>
        ))}
      </View>

      {/* Recommendations */}
      <Text style={styles.sectionTitle}>Recommended actions</Text>
      {recommendations.length === 0 ? (
        <Text style={styles.empty}>No recommendations right now.</Text>
      ) : (
        recommendations.map((rec, i) => (
          <View key={i} style={styles.recRow}>
            <Text style={styles.recIcon}>{rec.icon}</Text>
            <View style={styles.recBody}>
              <Text style={styles.recTitle}>{rec.title}</Text>
              <Text style={styles.recDesc}>{rec.description}</Text>
            </View>
          </View>
        ))
      )}

      {/* Insights */}
      <View style={styles.insightHeader}>
        <Text style={styles.sectionTitle}>Insights</Text>
        <Pressable onPress={handleRefresh} disabled={refreshing}>
          {refreshing ? <ActivityIndicator size="small" color={colors.accent} /> : <Text style={styles.refresh}>↻ Refresh</Text>}
        </Pressable>
      </View>
      {loading && visible.length === 0 ? (
        <ActivityIndicator color={colors.accent} style={{ marginTop: spacing.lg }} />
      ) : visible.length === 0 ? (
        <Text style={styles.empty}>No insights yet. Check back as you create more moments together.</Text>
      ) : (
        visible.map((insight) => (
          <View key={insight.id} style={styles.insightRow}>
            <Text style={styles.insightIcon}>{AI_INSIGHT_ICONS[insight.insight_type] ?? '💡'}</Text>
            <View style={styles.insightBody}>
              <Text style={styles.insightText}>{insight.content}</Text>
              <Text style={styles.insightMeta}>
                {insight.insight_type} · {Math.round(insight.confidence_score * 100)}% confidence
              </Text>
            </View>
          </View>
        ))
      )}

      {/* Usage */}
      <Text style={styles.sectionTitle}>Usage</Text>
      <View style={styles.usageCard}>
        <View style={styles.usageRow}>
          <Text style={styles.usageLabel}>Total AI requests</Text>
          <Text style={styles.usageValue}>{usage?.total_requests ?? 0}</Text>
        </View>
        <View style={styles.usageRow}>
          <Text style={styles.usageLabel}>Total tokens</Text>
          <Text style={styles.usageValue}>{usage?.total_tokens ?? 0}</Text>
        </View>
        <View style={styles.usageRow}>
          <Text style={styles.usageLabel}>Today</Text>
          <Text style={styles.usageValue}>
            {usage?.today_requests ?? 0} req · {usage?.today_tokens ?? 0} tokens
          </Text>
        </View>
        {(usage?.by_model ?? []).map((m) => (
          <View key={m.model_name} style={styles.usageRow}>
            <Text style={styles.usageLabel} numberOfLines={1}>{m.model_name}</Text>
            <Text style={styles.usageValue}>
              {m.requests} req · {m.tokens} tok
            </Text>
          </View>
        ))}
      </View>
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
  filters: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    marginTop: spacing.md,
    marginBottom: spacing.xs,
  },
  chip: {
    backgroundColor: colors.surface,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    marginRight: spacing.sm,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  chipActive: {
    backgroundColor: colors.accentSoft,
    borderColor: colors.accent,
  },
  chipText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    textTransform: 'capitalize',
  },
  chipTextActive: {
    color: colors.accent,
    fontWeight: '700',
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  insightHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  refresh: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  recRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  recIcon: {
    fontSize: 20,
    marginRight: spacing.md,
  },
  recBody: {
    flex: 1,
  },
  recTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  recDesc: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  insightRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
  },
  insightIcon: {
    fontSize: 18,
    marginRight: spacing.sm,
    marginTop: 2,
  },
  insightBody: {
    flex: 1,
  },
  insightText: {
    color: colors.textPrimary,
    fontSize: typography.body,
    lineHeight: 22,
  },
  insightMeta: {
    color: colors.textSecondary,
    fontSize: 11,
    marginTop: spacing.xs,
    textTransform: 'capitalize',
  },
  usageCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    borderWidth: 1,
    borderColor: colors.border,
    marginBottom: spacing.lg,
  },
  usageRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    paddingVertical: spacing.xs,
  },
  usageLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    flex: 1,
    marginRight: spacing.sm,
  },
  usageValue: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
});
