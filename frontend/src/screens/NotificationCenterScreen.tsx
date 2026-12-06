import React, { useCallback, useEffect } from 'react';
import { FlatList, Pressable, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import {
  deleteNotification,
  fetchNotifications,
  fetchUnreadCount,
  markAllNotificationsRead,
  markNotificationRead,
  setActiveCategory,
} from '../store/slices/notificationSlice';
import { colors, radius, spacing, typography } from '../theme';
import { NOTIFICATION_CATEGORIES } from '../types/notifications';

type Props = NativeStackScreenProps<RootStackParamList, 'Notifications'>;

const CATEGORY_ICONS: Record<string, string> = {
  system: '🛡️',
  emotional: '💞',
  activity: '⚡',
  ai: '🤖',
  engagement: '🔥',
};

export default function NotificationCenterScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { notifications, unreadCount, activeCategory, loading } = useAppSelector((s) => s.notifications);

  useFocusEffect(
    useCallback(() => {
      dispatch(fetchNotifications({ category: activeCategory }));
      dispatch(fetchUnreadCount());
    }, [dispatch, activeCategory]),
  );

  useEffect(() => {
    dispatch(fetchNotifications({ category: activeCategory }));
  }, [dispatch, activeCategory]);

  return (
    <Screen>
      <FlatList
        data={notifications}
        keyExtractor={(item) => String(item.id)}
        contentContainerStyle={styles.content}
        ListHeaderComponent={
          <>
            <View style={styles.header}>
              <View>
                <Text style={styles.title}>Notifications</Text>
                <Text style={styles.subtitle}>
                  {unreadCount > 0 ? `${unreadCount} unread` : 'You’re all caught up 💚'}
                </Text>
              </View>
              <View style={styles.headerActions}>
                {unreadCount > 0 ? (
                  <Pressable style={styles.readAll} onPress={() => dispatch(markAllNotificationsRead())}>
                    <Text style={styles.readAllText}>Read all</Text>
                  </Pressable>
                ) : null}
                <Pressable style={styles.settingsBtn} onPress={() => navigation.navigate('NotificationSettings')}>
                  <Text style={styles.settingsText}>⚙️</Text>
                </Pressable>
              </View>
            </View>

            {/* Filters */}
            <View style={styles.filters}>
              {NOTIFICATION_CATEGORIES.map((cat) => (
                <Pressable
                  key={cat.key}
                  style={[styles.chip, activeCategory === cat.key && styles.chipActive]}
                  onPress={() => dispatch(setActiveCategory(cat.key))}
                >
                  <Text style={styles.chipIcon}>{cat.icon}</Text>
                  <Text style={[styles.chipText, activeCategory === cat.key && styles.chipTextActive]}>
                    {cat.label}
                  </Text>
                </Pressable>
              ))}
            </View>
          </>
        }
        ListEmptyComponent={
          !loading ? <Text style={styles.empty}>No notifications here yet.</Text> : null
        }
        renderItem={({ item }) => (
          <Pressable
            style={[styles.row, !item.is_read && styles.rowUnread]}
            onPress={() => {
              if (!item.is_read) {
                dispatch(markNotificationRead(item.id));
              }
              navigation.navigate('NotificationDetail', { notificationId: item.id });
            }}
            onLongPress={() => dispatch(deleteNotification(item.id))}
          >
            <Text style={styles.rowIcon}>{CATEGORY_ICONS[item.category] ?? '🔔'}</Text>
            <View style={styles.rowBody}>
              <Text style={[styles.rowTitle, !item.is_read && styles.rowTitleUnread]} numberOfLines={1}>
                {item.title}
              </Text>
              <Text style={styles.rowMessage} numberOfLines={2}>
                {item.message}
              </Text>
              <Text style={styles.rowTime}>{timeAgo(item.created_at)}</Text>
            </View>
            {!item.is_read ? <View style={styles.unreadDot} /> : null}
          </Pressable>
        )}
      />
    </Screen>
  );
}

export function timeAgo(iso: string): string {
  const ts = Date.parse(iso);
  if (Number.isNaN(ts)) return '';
  const seconds = Math.max(0, Math.floor((Date.now() - ts) / 1000));
  if (seconds < 60) return 'just now';
  const minutes = Math.floor(seconds / 60);
  if (minutes < 60) return `${minutes}m ago`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours}h ago`;
  const days = Math.floor(hours / 24);
  return `${days}d ago`;
}

const styles = StyleSheet.create({
  content: {
    padding: 24,
    paddingBottom: 48,
  },
  header: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginTop: spacing.lg,
  },
  title: {
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
  },
  subtitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.xs,
  },
  headerActions: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  readAll: {
    backgroundColor: colors.surface,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    marginRight: spacing.sm,
  },
  readAllText: {
    color: colors.accent,
    fontWeight: '600',
  },
  settingsBtn: {
    backgroundColor: colors.surface,
    borderRadius: radius.pill,
    padding: spacing.sm,
  },
  settingsText: {
    fontSize: 18,
  },
  filters: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    marginTop: spacing.md,
    marginBottom: spacing.xs,
  },
  chip: {
    flexDirection: 'row',
    alignItems: 'center',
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
  chipIcon: {
    fontSize: 13,
    marginRight: 4,
  },
  chipText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  chipTextActive: {
    color: colors.accent,
    fontWeight: '700',
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginVertical: spacing.xs,
    borderWidth: 1,
    borderColor: colors.border,
  },
  rowUnread: {
    borderColor: colors.accent,
    backgroundColor: colors.surfaceAlt,
  },
  rowIcon: {
    fontSize: 20,
    marginRight: spacing.md,
    marginTop: 2,
  },
  rowBody: {
    flex: 1,
  },
  rowTitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  rowTitleUnread: {
    color: colors.textPrimary,
  },
  rowMessage: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
    lineHeight: 18,
  },
  rowTime: {
    color: colors.textSecondary,
    fontSize: 11,
    marginTop: spacing.xs,
  },
  unreadDot: {
    width: 8,
    height: 8,
    borderRadius: 4,
    backgroundColor: colors.accent,
    marginLeft: spacing.sm,
    marginTop: 6,
  },
});
