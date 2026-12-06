import React, { useEffect } from 'react';
import { FlatList, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchLogs } from '../store/slices/vaultSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'VaultLogs'>;

const ACTION_ICONS: Record<string, string> = {
  view: '👁️',
  download: '⬇️',
  upload: '⬆️',
  update: '✏️',
  delete: '🗑️',
  unlock: '🔓',
  lock: '🔒',
  denied: '🚫',
};

export default function VaultLogsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { logs, loading } = useAppSelector((s) => s.vault);

  useEffect(() => {
    dispatch(fetchLogs());
  }, [dispatch]);

  return (
    <Screen>
      <FlatList
        data={logs}
        keyExtractor={(item) => String(item.id)}
        contentContainerStyle={styles.content}
        ListHeaderComponent={
          <>
            <Text style={styles.title}>Audit log</Text>
            <Text style={styles.subtitle}>Every sensitive vault action, recorded.</Text>
          </>
        }
        ListEmptyComponent={
          !loading ? <Text style={styles.empty}>No vault activity yet.</Text> : null
        }
        renderItem={({ item }) => (
          <View style={styles.row}>
            <Text style={styles.icon}>{ACTION_ICONS[item.action] ?? '•'}</Text>
            <View style={styles.body}>
              <Text style={styles.action}>{item.action}</Text>
              <Text style={styles.detail}>
                {item.item_title ?? '(vault)'} · {item.user_name ?? 'partner'}
              </Text>
            </View>
            <View style={styles.meta}>
              <Text style={styles.time}>{item.created_at.slice(0, 16).replace('T', ' ')}</Text>
              {item.ip_address ? <Text style={styles.ip}>{item.ip_address}</Text> : null}
            </View>
          </View>
        )}
      />
    </Screen>
  );
}

const styles = StyleSheet.create({
  content: {
    padding: 24,
    paddingBottom: 48,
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
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  icon: {
    fontSize: 18,
    marginRight: spacing.md,
  },
  body: {
    flex: 1,
  },
  action: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
    textTransform: 'capitalize',
  },
  detail: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  meta: {
    alignItems: 'flex-end',
  },
  time: {
    color: colors.textSecondary,
    fontSize: 11,
  },
  ip: {
    color: colors.textSecondary,
    fontSize: 10,
    marginTop: 2,
  },
});
