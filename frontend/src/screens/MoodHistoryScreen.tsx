import React, { useEffect, useMemo, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import MoodPieChart from '../components/charts/MoodPieChart';
import MoodTrendChart from '../components/charts/MoodTrendChart';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import {
  fetchCheckins,
  fetchMoodHistory,
  fetchScoreHistory,
} from '../store/slices/wellnessSlice';
import { colors, radius, spacing, typography } from '../theme';
import { Mood } from '../types/wellness';

type Props = NativeStackScreenProps<RootStackParamList, 'MoodHistory'>;

const PERIODS = [7, 30, 90];

export default function MoodHistoryScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { moods, partnerMoods, checkins, scoreHistory, catalog } = useAppSelector((s) => s.wellness);
  const [days, setDays] = useState(30);

  useEffect(() => {
    dispatch(fetchMoodHistory(days));
    dispatch(fetchCheckins(days));
    dispatch(fetchScoreHistory(14));
  }, [dispatch, days]);

  const trend = useMemo(() => {
    const byDate = new Map<string, number[]>();
    const add = (m: Mood) => {
      const list = byDate.get(m.mood_date) ?? [];
      list.push(m.valence);
      byDate.set(m.mood_date, list);
    };
    moods.forEach(add);
    partnerMoods.forEach(add);
    return Array.from(byDate.entries())
      .sort((a, b) => (a[0] < b[0] ? -1 : 1))
      .map(([date, vals]) => ({
        date,
        value: vals.reduce((s, v) => s + v, 0) / vals.length,
      }));
  }, [moods, partnerMoods]);

  const distribution = useMemo(() => {
    const counts = new Map<string, number>();
    moods.forEach((m) => counts.set(m.mood_type, (counts.get(m.mood_type) ?? 0) + 1));
    return Array.from(counts.entries())
      .sort((a, b) => b[1] - a[1])
      .map(([type, count]) => ({
        label: `${catalog[type as keyof typeof catalog]?.emoji ?? ''} ${catalog[type as keyof typeof catalog]?.label ?? type}`,
        value: count,
        color: catalog[type as keyof typeof catalog]?.color ?? '#94A3B8',
      }));
  }, [moods, catalog]);

  const avgConnection = useMemo(() => {
    const scores = checkins.map((c) => c.connection_score).filter((s): s is number => s != null);
    if (scores.length === 0) {
      return null;
    }
    return scores.reduce((s, v) => s + v, 0) / scores.length;
  }, [checkins]);

  const dominantMood = distribution[0];

  const pulseBars = scoreHistory.slice(-14);

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>History & trends</Text>
        <View style={styles.headerSpacer} />
      </View>

      {/* Period toggle */}
      <View style={styles.periodRow}>
        {PERIODS.map((period) => (
          <Pressable
            key={period}
            onPress={() => setDays(period)}
            style={[styles.periodChip, days === period && styles.periodChipActive]}
          >
            <Text style={[styles.periodText, days === period && styles.periodTextActive]}>{period}d</Text>
          </Pressable>
        ))}
      </View>

      {/* Weekly summary cards */}
      <View style={styles.summaryRow}>
        <View style={styles.summaryCard}>
          <Text style={styles.summaryValue}>{avgConnection != null ? avgConnection.toFixed(1) : '—'}</Text>
          <Text style={styles.summaryLabel}>Avg connection /10</Text>
        </View>
        <View style={styles.summaryCard}>
          <Text style={styles.summaryValue}>{checkins.length}</Text>
          <Text style={styles.summaryLabel}>Check-ins</Text>
        </View>
        <View style={styles.summaryCard}>
          <Text style={styles.summaryValue}>{dominantMood?.value ?? 0}</Text>
          <Text style={styles.summaryLabel}>Moods logged</Text>
        </View>
      </View>

      <Text style={styles.sectionTitle}>Mood trend</Text>
      <View style={styles.chartCard}>
        <MoodTrendChart data={trend} />
      </View>

      {dominantMood ? (
        <>
          <Text style={styles.sectionTitle}>Emotional mix</Text>
          <View style={styles.chartCard}>
            <MoodPieChart slices={distribution} />
          </View>
        </>
      ) : null}

      {pulseBars.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Relationship Pulse (14 days)</Text>
          <View style={styles.pulseRow}>
            {pulseBars.map((bar) => (
              <View key={bar.date} style={styles.pulseCol}>
                <View style={styles.pulseTrack}>
                  <View
                    style={[
                      styles.pulseFill,
                      {
                        height: `${Math.max(6, bar.score)}%`,
                        backgroundColor: bar.score < 40 ? colors.danger : bar.score < 70 ? colors.warning : colors.accent,
                      },
                    ]}
                  />
                </View>
                <Text style={styles.pulseDay}>{bar.date.slice(8)}</Text>
              </View>
            ))}
          </View>
        </>
      ) : null}

      <Text style={styles.sectionTitle}>You said</Text>
      {moods.slice(0, 6).map((mood) => (
        <View key={mood.id} style={styles.historyRow}>
          <Text style={styles.historyEmoji}>{mood.emoji}</Text>
          <View style={styles.historyBody}>
            <Text style={styles.historyLabel}>
              {mood.label} · {mood.mood_date}
            </Text>
            {mood.note ? <Text style={styles.historyNote}>{mood.note}</Text> : null}
          </View>
          <Text style={styles.historyIntensity}>{'●'.repeat(mood.intensity)}</Text>
        </View>
      ))}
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
  periodRow: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginVertical: spacing.md,
  },
  periodChip: {
    paddingHorizontal: spacing.md,
    paddingVertical: 6,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
  },
  periodChipActive: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  periodText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  periodTextActive: {
    color: colors.white,
  },
  summaryRow: {
    flexDirection: 'row',
    gap: spacing.sm,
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
    marginTop: spacing.xl,
    marginBottom: spacing.sm,
  },
  chartCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
  },
  pulseRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: 4,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
  },
  pulseCol: {
    flex: 1,
    alignItems: 'center',
  },
  pulseTrack: {
    height: 70,
    width: '100%',
    backgroundColor: colors.surfaceAlt,
    borderRadius: 4,
    justifyContent: 'flex-end',
    overflow: 'hidden',
  },
  pulseFill: {
    width: '100%',
    borderRadius: 4,
  },
  pulseDay: {
    color: colors.textSecondary,
    fontSize: 9,
    marginTop: 2,
  },
  historyRow: {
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
  historyEmoji: {
    fontSize: 26,
  },
  historyBody: {
    flex: 1,
  },
  historyLabel: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  historyNote: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  historyIntensity: {
    color: colors.accent,
    fontSize: 10,
  },
});
