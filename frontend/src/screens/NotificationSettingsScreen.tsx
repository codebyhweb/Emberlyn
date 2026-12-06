import React, { useEffect, useState } from 'react';
import { StyleSheet, Switch, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchPreferences, updatePreference } from '../store/slices/notificationSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'NotificationSettings'>;

const CATEGORY_META: { key: string; label: string; icon: string }[] = [
  { key: 'emotional', label: 'Emotional', icon: '💞' },
  { key: 'activity', label: 'Activity', icon: '⚡' },
  { key: 'ai', label: 'AI insights', icon: '🤖' },
  { key: 'engagement', label: 'Engagement', icon: '🔥' },
  { key: 'system', label: 'System & security', icon: '🛡️' },
];

const CHANNELS = ['in_app', 'push'] as const;

export default function NotificationSettingsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { preferences } = useAppSelector((s) => s.notifications);
  const [quiet, setQuiet] = useState(false);

  useEffect(() => {
    dispatch(fetchPreferences());
  }, [dispatch]);

  // Quiet mode = mute the whole "engagement" category (push + in-app).
  useEffect(() => {
    const engagementPush = preferences?.engagement?.push ?? true;
    setQuiet(engagementPush === false);
  }, [preferences]);

  const toggle = (category: string, channel: string, enabled: boolean) => {
    dispatch(updatePreference({ category, channel, enabled }));
  };

  const toggleQuiet = (value: boolean) => {
    setQuiet(value);
    dispatch(updatePreference({ category: 'engagement', channel: 'push', enabled: !value }));
    dispatch(updatePreference({ category: 'engagement', channel: 'in_app', enabled: !value }));
  };

  return (
    <Screen scroll>
      <Text style={styles.title}>Notification settings</Text>
      <Text style={styles.subtitle}>Control what reaches you — without missing the moments.</Text>

      {/* Quiet mode */}
      <View style={styles.quietCard}>
        <View style={styles.quietText}>
          <Text style={styles.quietLabel}>🌙 Do-not-disturb</Text>
          <Text style={styles.quietHint}>Mutes engagement nudges (streaks, inactivity, reminders)</Text>
        </View>
        <Switch
          value={quiet}
          onValueChange={toggleQuiet}
          trackColor={{ false: colors.border, true: colors.accent }}
          thumbColor={quiet ? '#06251D' : colors.textSecondary}
        />
      </View>

      {CATEGORY_META.map((cat) => (
        <View key={cat.key} style={styles.categoryCard}>
          <Text style={styles.categoryLabel}>
            {cat.icon} {cat.label}
          </Text>
          <View style={styles.channelRow}>
            {CHANNELS.map((channel) => {
              const enabled = preferences?.[cat.key]?.[channel] ?? true;
              return (
                <View key={channel} style={styles.channelItem}>
                  <Text style={styles.channelLabel}>{channel === 'push' ? 'Push' : 'In-app'}</Text>
                  <Switch
                    value={enabled}
                    onValueChange={(value) => toggle(cat.key, channel, value)}
                    trackColor={{ false: colors.border, true: colors.accent }}
                    thumbColor={enabled ? '#06251D' : colors.textSecondary}
                  />
                </View>
              );
            })}
          </View>
        </View>
      ))}

      <Text style={styles.note}>
        🔒 Push is FCM-ready — register your device token in the app to receive push. In-app
        notifications always work.
      </Text>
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
  quietCard: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    backgroundColor: colors.accentSoft,
    borderRadius: radius.md,
    padding: spacing.md,
    marginTop: spacing.lg,
  },
  quietText: {
    flex: 1,
    marginRight: spacing.md,
  },
  quietLabel: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '700',
  },
  quietHint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  categoryCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginTop: spacing.md,
    borderWidth: 1,
    borderColor: colors.border,
  },
  categoryLabel: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  channelRow: {
    flexDirection: 'row',
    marginTop: spacing.sm,
  },
  channelItem: {
    flexDirection: 'row',
    alignItems: 'center',
    marginRight: spacing.lg,
  },
  channelLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginRight: spacing.sm,
  },
  note: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.lg,
    lineHeight: 20,
  },
});
