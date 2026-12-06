import React, { useEffect } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { deleteNotification, fetchNotifications } from '../store/slices/notificationSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'NotificationDetail'>;

const CATEGORY_ICONS: Record<string, string> = {
  system: '🛡️',
  emotional: '💞',
  activity: '⚡',
  ai: '🤖',
  engagement: '🔥',
};

export default function NotificationDetailScreen({ navigation, route }: Props) {
  const { notificationId } = route.params;
  const dispatch = useAppDispatch();
  const { notifications } = useAppSelector((s) => s.notifications);
  const notification = notifications.find((n) => n.id === notificationId);

  useEffect(() => {
    if (!notification) {
      dispatch(fetchNotifications({}));
    }
  }, [notification, dispatch]);

  if (!notification) {
    return (
      <Screen>
        <Text style={styles.empty}>Notification not found.</Text>
      </Screen>
    );
  }

  return (
    <Screen scroll>
      <View style={styles.card}>
        <Text style={styles.icon}>{CATEGORY_ICONS[notification.category] ?? '🔔'}</Text>
        <Text style={styles.title}>{notification.title}</Text>
        <Text style={styles.category}>{notification.category} · {notification.created_at.slice(0, 16).replace('T', ' ')}</Text>
        <Text style={styles.message}>{notification.message}</Text>
      </View>

      <Pressable style={styles.deleteBtn} onPress={() => dispatch(deleteNotification(notification.id)).then(() => navigation.goBack())}>
        <Text style={styles.deleteText}>Delete notification</Text>
      </Pressable>
    </Screen>
  );
}

const styles = StyleSheet.create({
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
    padding: spacing.lg,
  },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.lg,
    marginTop: spacing.lg,
    borderWidth: 1,
    borderColor: colors.border,
  },
  icon: {
    fontSize: 32,
  },
  title: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.md,
  },
  category: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.xs,
    textTransform: 'capitalize',
  },
  message: {
    color: colors.textPrimary,
    fontSize: typography.body,
    lineHeight: 24,
    marginTop: spacing.md,
  },
  deleteBtn: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    paddingVertical: spacing.md,
    alignItems: 'center',
    marginTop: spacing.lg,
    borderWidth: 1,
    borderColor: colors.border,
  },
  deleteText: {
    color: colors.danger,
    fontWeight: '600',
  },
});
