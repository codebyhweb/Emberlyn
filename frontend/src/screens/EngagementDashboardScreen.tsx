import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Switch, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import {
  createReminder,
  deleteReminder,
  fetchEngagementNudges,
  fetchEngagementSummary,
  fetchReminders,
} from '../store/slices/notificationSlice';
import { colors, radius, spacing, typography } from '../theme';
import { STREAK_LABELS } from '../types/notifications';

type Props = NativeStackScreenProps<RootStackParamList, 'Engagement'>;

export default function EngagementDashboardScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { summary, streaks, nudges, reminders } = useAppSelector((s) => s.notifications);

  const [showForm, setShowForm] = useState(false);
  const [reminderTitle, setReminderTitle] = useState('');
  const [reminderType, setReminderType] = useState<'checkin' | 'memory' | 'task' | 'bill'>('checkin');

  useEffect(() => {
    dispatch(fetchEngagementSummary());
    dispatch(fetchEngagementNudges());
    dispatch(fetchReminders());
  }, [dispatch]);

  const scheduleNow = async () => {
    if (!reminderTitle.trim()) return;
    const scheduledAt = new Date(Date.now() + 24 * 3600 * 1000).toISOString().slice(0, 19).replace('T', ' ');
    await dispatch(
      createReminder({
        reminder_type: reminderType,
        title: reminderTitle.trim(),
        scheduled_at: scheduledAt,
      }),
    );
    setReminderTitle('');
    setShowForm(false);
  };

  return (
    <Screen scroll keyboard>
      <Text style={styles.title}>Engagement</Text>
      <Text style={styles.subtitle}>Your habits, streaks and connection pulse.</Text>

      {/* Score */}
      <View style={styles.scoreCard}>
        <Text style={styles.scoreLabel}>Engagement score</Text>
        <Text style={styles.scoreValue}>{summary?.engagement_score ?? 0}</Text>
        <Text style={styles.scoreHint}>
          Today: {summary?.activity.today_events ?? 0} actions · {summary?.activity.today_messages ?? 0} messages
        </Text>
      </View>

      {/* Streaks */}
      <Text style={styles.sectionTitle}>Streaks</Text>
      <View style={styles.streakGrid}>
        {streaks.map((streak) => {
          const meta = STREAK_LABELS[streak.streak_type] ?? { label: streak.streak_type, icon: '🔥' };
          return (
            <View key={streak.streak_type} style={styles.streakCard}>
              <Text style={styles.streakIcon}>{meta.icon}</Text>
              <Text style={styles.streakValue}>{streak.current_streak}🔥</Text>
              <Text style={styles.streakLabel}>{meta.label}</Text>
              <Text style={styles.streakBest}>best {streak.longest_streak}</Text>
            </View>
          );
        })}
      </View>

      {/* Nudges */}
      {nudges.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Gentle nudges</Text>
          {nudges.map((nudge, i) => (
            <View key={i} style={styles.nudgeCard}>
              <Text style={styles.nudgeText}>{nudge.message}</Text>
            </View>
          ))}
        </>
      ) : null}

      {/* Reminders */}
      <View style={styles.reminderHeader}>
        <Text style={styles.sectionTitle}>Reminders</Text>
        <Pressable onPress={() => setShowForm((v) => !v)}>
          <Text style={styles.addText}>{showForm ? 'Cancel' : '＋ Schedule'}</Text>
        </Pressable>
      </View>

      {showForm ? (
        <View style={styles.formCard}>
          <View style={styles.typeRow}>
            {(['checkin', 'memory', 'task', 'bill'] as const).map((t) => (
              <Pressable
                key={t}
                style={[styles.typeChip, reminderType === t && styles.typeChipActive]}
                onPress={() => setReminderType(t)}
              >
                <Text style={[styles.typeText, reminderType === t && styles.typeTextActive]}>{t}</Text>
              </Pressable>
            ))}
          </View>
          <AppTextInput
            label="Reminder title"
            value={reminderTitle}
            onChangeText={setReminderTitle}
            placeholder="e.g. Evening check-in"
          />
          <AppButton title="Schedule for tomorrow" onPress={scheduleNow} disabled={!reminderTitle.trim()} />
        </View>
      ) : null}

      {reminders.length === 0 ? (
        <Text style={styles.empty}>No reminders scheduled.</Text>
      ) : (
        reminders.map((reminder) => (
          <View key={reminder.id} style={styles.reminderRow}>
            <View style={styles.reminderBody}>
              <Text style={styles.reminderTitle}>{reminder.title}</Text>
              <Text style={styles.reminderMeta}>
                {reminder.reminder_type} · {reminder.scheduled_at.slice(0, 16).replace('T', ' ')}
              </Text>
            </View>
            <Pressable onPress={() => dispatch(deleteReminder(reminder.id))} hitSlop={8}>
              <Text style={styles.reminderDelete}>✕</Text>
            </Pressable>
          </View>
        ))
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
  scoreCard: {
    backgroundColor: colors.accentSoft,
    borderRadius: radius.md,
    padding: spacing.lg,
    marginTop: spacing.lg,
    alignItems: 'center',
  },
  scoreLabel: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  scoreValue: {
    color: colors.textPrimary,
    fontSize: 44,
    fontWeight: '800',
    marginTop: spacing.xs,
  },
  scoreHint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.xs,
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  streakGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
  },
  streakCard: {
    width: '31%',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  streakIcon: {
    fontSize: 22,
  },
  streakValue: {
    color: colors.accent,
    fontSize: typography.heading,
    fontWeight: '800',
    marginTop: spacing.xs,
  },
  streakLabel: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    fontWeight: '600',
    marginTop: 2,
  },
  streakBest: {
    color: colors.textSecondary,
    fontSize: 10,
    marginTop: 2,
  },
  nudgeCard: {
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
  },
  nudgeText: {
    color: colors.textPrimary,
    fontSize: typography.body,
    lineHeight: 22,
  },
  reminderHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  addText: {
    color: colors.accent,
    fontWeight: '700',
    fontSize: typography.caption,
  },
  formCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.md,
    borderWidth: 1,
    borderColor: colors.border,
  },
  typeRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    marginBottom: spacing.sm,
  },
  typeChip: {
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    marginRight: spacing.sm,
    marginBottom: spacing.sm,
  },
  typeChipActive: {
    backgroundColor: colors.accentSoft,
  },
  typeText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    textTransform: 'capitalize',
  },
  typeTextActive: {
    color: colors.accent,
    fontWeight: '700',
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  reminderRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  reminderBody: {
    flex: 1,
  },
  reminderTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  reminderMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
    textTransform: 'capitalize',
  },
  reminderDelete: {
    color: colors.danger,
    fontSize: 16,
    marginLeft: spacing.sm,
  },
});
