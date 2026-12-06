import React, { useEffect } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { CompositeScreenProps } from '@react-navigation/native';
import type { BottomTabScreenProps } from '@react-navigation/bottom-tabs';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import PulseGauge from '../components/charts/PulseGauge';
import Screen from '../components/Screen';
import BottomNav from '../components/BottomNav';
import { MainTabParamList, RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchInsights, fetchScore, fetchToday } from '../store/slices/wellnessSlice';
import { colors, radius, spacing, typography } from '../theme';
import { Mood, RelationshipInsight, StreakInfo } from '../types/wellness';

type Props = CompositeScreenProps<
  BottomTabScreenProps<MainTabParamList, 'Feel'>,
  NativeStackScreenProps<RootStackParamList>
>;

const INSIGHT_ICONS: Record<string, string> = {
  positive: '💚',
  engagement: '📸',
  communication: '💬',
  support: '🤗',
  warning: '⚠️',
  trend: '📈',
};

const STREAK_LABELS: Record<string, string> = {
  checkin: 'Daily check-ins',
  communication: 'Chatting',
  memory: 'Memories',
  task: 'Tasks',
};

export default function EmotionalDashboardScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { todayMood, partnerMood, score, insights } = useAppSelector((s) => s.wellness);
  const { user } = useAppSelector((s) => s.auth);
  const myId = user?.id;

  useEffect(() => {
    dispatch(fetchToday());
    dispatch(fetchScore());
    dispatch(fetchInsights());
  }, [dispatch]);

  const streakList: StreakInfo[] = score?.streaks ? Object.values(score.streaks) : [];

  return (
    <View style={styles.shell}>
      <Screen scroll>
        <Text style={styles.title}>Wellness</Text>
      <Text style={styles.subtitle}>How are you both feeling today?</Text>

      <AppButton title={todayMood ? 'Update today’s check-in' : 'Check in today'} onPress={() => navigation.navigate('MoodCheckIn')} />

      {/* Relationship Pulse */}
      <View style={styles.card}>
        <PulseGauge score={score?.score ?? 0} />
        <View style={styles.avgRow}>
          <View style={styles.avgBox}>
            <Text style={styles.avgValue}>{score?.week_avg != null ? Math.round(score.week_avg) : '—'}</Text>
            <Text style={styles.avgLabel}>7-day avg</Text>
          </View>
          <View style={styles.avgBox}>
            <Text style={styles.avgValue}>{score?.month_avg != null ? Math.round(score.month_avg) : '—'}</Text>
            <Text style={styles.avgLabel}>30-day avg</Text>
          </View>
          <View style={styles.avgBox}>
            <Text style={styles.avgValue}>{score?.factors?.raw?.messages ?? 0}</Text>
            <Text style={styles.avgLabel}>msgs today</Text>
          </View>
        </View>
      </View>

      {/* Today's moods */}
      <Text style={styles.sectionTitle}>Today</Text>
      <View style={styles.moodRow}>
        <MoodCard title={myId ? 'You' : 'You'} mood={todayMood} mine />
        <MoodCard title="Partner" mood={partnerMood} />
      </View>

      {/* Streaks */}
      <Text style={styles.sectionTitle}>Streaks</Text>
      <View style={styles.streakRow}>
        {streakList.map((streak) => (
          <View key={streak.streak_type} style={styles.streakChip}>
            <Text style={styles.streakEmoji}>🔥</Text>
            <Text style={styles.streakValue}>{streak.current_streak}</Text>
            <Text style={styles.streakLabel}>{STREAK_LABELS[streak.streak_type] ?? streak.streak_type}</Text>
          </View>
        ))}
      </View>

      {/* Insights */}
      <Text style={styles.sectionTitle}>Insights</Text>
      {insights.length === 0 ? (
        <Text style={styles.emptyText}>Insights appear as you and your partner share moments together.</Text>
      ) : (
        insights.slice(0, 2).map((insight) => <InsightCard key={insight.id} insight={insight} />)
      )}
      <AppButton title="View all insights" onPress={() => navigation.navigate('Insights')} variant="outline" />
      <AppButton title="History & trends" onPress={() => navigation.navigate('MoodHistory')} variant="ghost" />
      </Screen>
      <BottomNav active="Feel" onNavigate={(tab) => navigation.navigate(tab)} />
    </View>
  );
}

function MoodCard({ title, mood, mine }: { title: string; mood: Mood | null; mine?: boolean }) {
  return (
    <View style={[styles.moodCard, styles.moodCardHalf]}>
      <Text style={styles.moodCardTitle}>{title}</Text>
      {mood ? (
        <>
          <Text style={styles.moodEmoji}>{mood.emoji}</Text>
          <Text style={[styles.moodLabel, { color: mood.color }]}>{mood.label}</Text>
          <View style={styles.intensityRow}>
            {[1, 2, 3, 4, 5].map((n) => (
              <View
                key={n}
                style={[styles.intensityDot, n <= mood.intensity && { backgroundColor: mood.color }]}
              />
            ))}
          </View>
          {mood.note ? (
            <Text style={styles.moodNote} numberOfLines={2}>
              {mood.note}
              {mine && mood.is_private ? ' 🔒' : ''}
            </Text>
          ) : (
            <Text style={styles.moodHint}>No note</Text>
          )}
        </>
      ) : (
        <Text style={styles.moodHint}>{mine ? 'Not checked in yet' : 'No mood yet'}</Text>
      )}
    </View>
  );
}

function InsightCard({ insight }: { insight: RelationshipInsight }) {
  return (
    <View style={styles.insightCard}>
      <Text style={styles.insightIcon}>{INSIGHT_ICONS[insight.insight_type] ?? '💡'}</Text>
      <View style={styles.insightBody}>
        <Text style={styles.insightTitle}>{insight.insight_title}</Text>
        {insight.insight_description ? (
          <Text style={styles.insightDescription}>{insight.insight_description}</Text>
        ) : null}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  shell: {
    flex: 1,
    backgroundColor: '#07100c',
  },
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
    marginBottom: spacing.md,
  },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.lg,
    alignItems: 'center',
    marginTop: spacing.md,
  },
  avgRow: {
    flexDirection: 'row',
    justifyContent: 'space-around',
    width: '100%',
    marginTop: spacing.md,
  },
  avgBox: {
    alignItems: 'center',
  },
  avgValue: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  avgLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.xl,
    marginBottom: spacing.sm,
  },
  moodRow: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  moodCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
  },
  moodCardHalf: {
    flex: 1,
    alignItems: 'center',
  },
  moodCardTitle: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginBottom: spacing.sm,
  },
  moodEmoji: {
    fontSize: 40,
  },
  moodLabel: {
    fontSize: typography.body,
    fontWeight: '700',
    marginTop: 4,
  },
  intensityRow: {
    flexDirection: 'row',
    gap: 4,
    marginTop: spacing.sm,
  },
  intensityDot: {
    width: 10,
    height: 10,
    borderRadius: 5,
    backgroundColor: colors.border,
  },
  moodNote: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    textAlign: 'center',
    marginTop: spacing.sm,
  },
  moodHint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    textAlign: 'center',
    marginTop: spacing.sm,
  },
  streakRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
  },
  streakChip: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    gap: 6,
  },
  streakEmoji: {
    fontSize: 16,
  },
  streakValue: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '800',
  },
  streakLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  emptyText: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginBottom: spacing.sm,
  },
  insightCard: {
    flexDirection: 'row',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
    gap: spacing.md,
  },
  insightIcon: {
    fontSize: 24,
  },
  insightBody: {
    flex: 1,
  },
  insightTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '700',
  },
  insightDescription: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
    lineHeight: 17,
  },
});
