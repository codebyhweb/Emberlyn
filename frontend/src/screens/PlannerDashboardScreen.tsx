import React, { useEffect } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { completeTask, fetchDashboard } from '../store/slices/plannerSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatDay, formatTime } from '../utils/date';

type Props = NativeStackScreenProps<RootStackParamList, 'Planner'>;

const PRIORITY_COLORS: Record<string, string> = {
  low: colors.textSecondary,
  medium: '#60A5FA',
  high: colors.warning,
  critical: colors.danger,
};

const MODULES = [
  { title: 'Tasks', icon: '✅', route: 'Tasks' as const },
  { title: 'Calendar', icon: '📅', route: 'Calendar' as const },
  { title: 'Goals', icon: '🎯', route: 'Goals' as const },
  { title: 'Bucket list', icon: '🗺️', route: 'BucketList' as const },
  { title: 'Habits', icon: '🔁', route: 'Habits' as const },
];

export default function PlannerDashboardScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { dashboard, loading } = useAppSelector((s) => s.planner);

  useEffect(() => {
    dispatch(fetchDashboard());
  }, [dispatch]);

  const stats = dashboard?.stats;

  return (
    <Screen scroll>
      <Text style={styles.title}>Planner</Text>
      <Text style={styles.subtitle}>Plan life together.</Text>

      {/* XP / level */}
      {stats ? (
        <View style={styles.xpCard}>
          <View style={styles.xpLeft}>
            <Text style={styles.levelBadge}>Lv {stats.level}</Text>
            <Text style={styles.xpText}>{stats.xp} XP</Text>
          </View>
          <View style={styles.badgeRow}>
            {stats.badges.slice(0, 3).map((badge) => (
              <View key={badge.key} style={styles.badgeChip}>
                <Text style={styles.badgeTitle}>{badge.title}</Text>
              </View>
            ))}
          </View>
        </View>
      ) : null}

      {/* Module shortcuts */}
      <View style={styles.modules}>
        {MODULES.map((m) => (
          <Pressable
            key={m.route}
            onPress={() => navigation.navigate(m.route)}
            style={styles.module}
          >
            <Text style={styles.moduleIcon}>{m.icon}</Text>
            <Text style={styles.moduleTitle}>{m.title}</Text>
          </Pressable>
        ))}
      </View>

      {loading && !dashboard ? (
        <Text style={styles.hint}>Loading your day…</Text>
      ) : (
        <>
          {/* Today's tasks */}
          <Text style={styles.sectionTitle}>Today's tasks</Text>
          {dashboard && dashboard.today_tasks.length === 0 ? (
            <Text style={styles.empty}>Nothing due today. Enjoy the moment! ✨</Text>
          ) : (
            dashboard?.today_tasks.map((task) => (
              <View key={task.id} style={styles.taskRow}>
                <Pressable
                  onPress={() => dispatch(completeTask(task.id))}
                  style={[styles.checkbox, task.status === 'completed' && styles.checkboxOn]}
                >
                  {task.status === 'completed' ? <Text style={styles.checkboxCheck}>✓</Text> : null}
                </Pressable>
                <Text
                  style={[
                    styles.taskTitle,
                    task.status === 'completed' && styles.taskDone,
                  ]}
                >
                  {task.title}
                </Text>
                <View style={[styles.priorityDot, { backgroundColor: PRIORITY_COLORS[task.priority] ?? colors.textSecondary }]} />
              </View>
            ))
          )}

          {/* Overdue */}
          {dashboard && dashboard.overdue_tasks.length > 0 ? (
            <>
              <Text style={[styles.sectionTitle, styles.overdueTitle]}>Overdue</Text>
              {dashboard.overdue_tasks.map((task) => (
                <Text key={task.id} style={styles.overdueItem}>
                  • {task.title}
                </Text>
              ))}
            </>
          ) : null}

          {/* Upcoming events */}
          <Text style={styles.sectionTitle}>Upcoming events</Text>
          {dashboard && dashboard.upcoming_events.length === 0 ? (
            <Text style={styles.empty}>No upcoming events.</Text>
          ) : (
            dashboard?.upcoming_events.slice(0, 4).map((event) => (
              <View key={`${event.id}-${event.occurrence ?? 0}`} style={styles.eventRow}>
                <Text style={styles.eventDate}>{formatDay(event.start_datetime)}</Text>
                <View style={styles.eventBody}>
                  <Text style={styles.eventTitle}>{event.title}</Text>
                  {event.all_day ? (
                    <Text style={styles.eventMeta}>All day</Text>
                  ) : (
                    <Text style={styles.eventMeta}>{formatTime(event.start_datetime)}</Text>
                  )}
                </View>
              </View>
            ))
          )}

          {/* Goals progress */}
          <Text style={styles.sectionTitle}>Goals</Text>
          {dashboard && dashboard.goals.length === 0 ? (
            <Text style={styles.empty}>No active goals yet.</Text>
          ) : (
            dashboard?.goals.map((goal) => (
              <View key={goal.id} style={styles.goalRow}>
                <View style={styles.goalTop}>
                  <Text style={styles.goalTitle} numberOfLines={1}>
                    {goal.title}
                  </Text>
                  <Text style={styles.goalPct}>{goal.progress_percent}%</Text>
                </View>
                <View style={styles.progressTrack}>
                  <View style={[styles.progressFill, { width: `${goal.progress_percent}%` }]} />
                </View>
              </View>
            ))
          )}

          {/* Habit streaks */}
          <Text style={styles.sectionTitle}>Habit streaks</Text>
          {dashboard && dashboard.habits.length === 0 ? (
            <Text style={styles.empty}>No habits yet.</Text>
          ) : (
            <View style={styles.streakRow}>
              {dashboard?.habits.map((habit) => (
                <View key={habit.id} style={styles.streakChip}>
                  <Text style={styles.streakEmoji}>{habit.icon ?? '🔁'}</Text>
                  <Text style={styles.streakValue}>🔥 {habit.stats.current_streak}</Text>
                </View>
              ))}
            </View>
          )}
        </>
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
    marginBottom: spacing.md,
  },
  xpCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.md,
  },
  xpLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  levelBadge: {
    color: colors.white,
    backgroundColor: colors.accent,
    borderRadius: radius.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: 2,
    fontWeight: '800',
  },
  xpText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  badgeRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.xs,
    marginTop: spacing.sm,
  },
  badgeChip: {
    backgroundColor: colors.accentSoft,
    borderRadius: radius.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: 2,
  },
  badgeTitle: {
    color: colors.accent,
    fontSize: 11,
    fontWeight: '700',
  },
  modules: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginBottom: spacing.sm,
  },
  module: {
    width: '31%',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    paddingVertical: spacing.md,
    alignItems: 'center',
  },
  moduleIcon: {
    fontSize: 24,
  },
  moduleTitle: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    fontWeight: '600',
    marginTop: 4,
  },
  hint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.lg,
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
    marginBottom: spacing.sm,
  },
  taskRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
    gap: spacing.sm,
  },
  checkbox: {
    width: 22,
    height: 22,
    borderRadius: 6,
    borderWidth: 2,
    borderColor: colors.accent,
    alignItems: 'center',
    justifyContent: 'center',
  },
  checkboxOn: {
    backgroundColor: colors.accent,
  },
  checkboxCheck: {
    color: colors.white,
    fontSize: 13,
    fontWeight: '800',
  },
  taskTitle: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.body,
  },
  taskDone: {
    color: colors.textSecondary,
    textDecorationLine: 'line-through',
  },
  priorityDot: {
    width: 10,
    height: 10,
    borderRadius: 5,
  },
  overdueItem: {
    color: colors.danger,
    fontSize: typography.body,
    marginBottom: 4,
  },
  eventRow: {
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
  eventDate: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
    width: 60,
  },
  eventBody: {
    flex: 1,
  },
  eventTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  eventMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  goalRow: {
    marginBottom: spacing.sm,
  },
  goalTop: {
    flexDirection: 'row',
    justifyContent: 'space-between',
  },
  goalTitle: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.body,
  },
  goalPct: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  progressTrack: {
    height: 8,
    borderRadius: 4,
    backgroundColor: colors.surfaceAlt,
    marginTop: 4,
    overflow: 'hidden',
  },
  progressFill: {
    height: '100%',
    borderRadius: 4,
    backgroundColor: colors.accent,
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
    fontSize: typography.caption,
    fontWeight: '700',
  },
});
