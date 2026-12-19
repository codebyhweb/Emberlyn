import React, { useEffect } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchInsights } from '../store/slices/wellnessSlice';
import { colors, radius, spacing, typography } from '../theme';
import { RelationshipInsight } from '../types/wellness';
import { formatDay } from '../utils/date';

type Props = NativeStackScreenProps<RootStackParamList, 'Insights'>;

const INSIGHT_META: Record<string, { icon: string; color: string }> = {
  positive: { icon: '💚', color: colors.success },
  engagement: { icon: '📸', color: colors.accent },
  communication: { icon: '💬', color: colors.accent },
  support: { icon: '🤗', color: colors.warning },
  warning: { icon: '⚠️', color: colors.danger },
  trend: { icon: '📈', color: colors.accent },
};

export default function InsightsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { insights } = useAppSelector((s) => s.wellness);

  useEffect(() => {
    dispatch(fetchInsights());
  }, [dispatch]);

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Insights</Text>
        <View style={styles.headerSpacer} />
      </View>

      <Text style={styles.subtitle}>Generated from your shared moments, conversations and check-ins.</Text>

      {insights.length === 0 ? (
        <Text style={styles.emptyText}>
          No insights yet. As you check in, chat and create memories together, Emberlyn will surface gentle,
          data-driven observations about your relationship.
        </Text>
      ) : (
        insights.map((insight) => <InsightCard key={insight.id} insight={insight} />)
      )}
    </Screen>
  );
}

function InsightCard({ insight }: { insight: RelationshipInsight }) {
  const meta = INSIGHT_META[insight.insight_type] ?? { icon: '💡', color: colors.textSecondary };
  return (
    <View style={styles.card}>
      <View style={[styles.iconWrap, { backgroundColor: `${meta.color}22` }]}>
        <Text style={styles.icon}>{meta.icon}</Text>
      </View>
      <View style={styles.body}>
        <Text style={styles.cardTitle}>{insight.insight_title}</Text>
        {insight.insight_description ? (
          <Text style={styles.cardDescription}>{insight.insight_description}</Text>
        ) : null}
        <Text style={styles.cardDate}>{formatDay(insight.insight_date)}</Text>
      </View>
    </View>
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
  subtitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginVertical: spacing.md,
  },
  emptyText: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginTop: spacing.xl,
    lineHeight: 22,
  },
  card: {
    flexDirection: 'row',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
    gap: spacing.md,
  },
  iconWrap: {
    width: 44,
    height: 44,
    borderRadius: radius.md,
    alignItems: 'center',
    justifyContent: 'center',
  },
  icon: {
    fontSize: 22,
  },
  body: {
    flex: 1,
  },
  cardTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '700',
  },
  cardDescription: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
    lineHeight: 18,
  },
  cardDate: {
    color: colors.textSecondary,
    fontSize: 11,
    marginTop: 4,
  },
});
