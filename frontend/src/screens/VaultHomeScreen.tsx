import React, { useCallback } from 'react';
import { FlatList, Pressable, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchPinStatus, fetchVault, lockVault } from '../store/slices/vaultSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatBytes, VAULT_TYPE_ICONS } from '../types/vault';

type Props = NativeStackScreenProps<RootStackParamList, 'Vault'>;

export default function VaultHomeScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { folders, items, stats, hasPin, unlocked, loading } = useAppSelector((s) => s.vault);

  useFocusEffect(
    useCallback(() => {
      dispatch(fetchVault({}));
      dispatch(fetchPinStatus());
    }, [dispatch]),
  );

  const recent = items.slice(0, 12);

  return (
    <Screen>
      <FlatList
        data={recent}
        keyExtractor={(item) => String(item.id)}
        numColumns={3}
        contentContainerStyle={styles.content}
        ListHeaderComponent={
          <>
            <View style={styles.header}>
              <View>
                <Text style={styles.title}>Vault</Text>
                <Text style={styles.subtitle}>Encrypted. Private. Just us.</Text>
              </View>
              {unlocked ? (
                <Pressable style={styles.lockBtn} onPress={() => dispatch(lockVault())}>
                  <Text style={styles.lockText}>🔒 Lock</Text>
                </Pressable>
              ) : (
                <Pressable style={styles.unlockBtn} onPress={() => navigation.navigate('VaultUnlock')}>
                  <Text style={styles.unlockText}>Unlock</Text>
                </Pressable>
              )}
            </View>

            {/* Stats */}
            <View style={styles.statsRow}>
              <View style={styles.statCard}>
                <Text style={styles.statValue}>{stats?.total_items ?? 0}</Text>
                <Text style={styles.statLabel}>Items</Text>
              </View>
              <View style={styles.statCard}>
                <Text style={styles.statValue}>{stats?.locked_items ?? 0}</Text>
                <Text style={styles.statLabel}>Locked</Text>
              </View>
              <Pressable style={styles.statCard} onPress={() => navigation.navigate('VaultLogs')}>
                <Text style={styles.statValue}>🕵️</Text>
                <Text style={styles.statLabel}>Audit log</Text>
              </Pressable>
            </View>

            {/* Folders */}
            <Text style={styles.sectionTitle}>Folders</Text>
            {folders.length === 0 ? (
              <Text style={styles.empty}>No folders yet — create one to organize.</Text>
            ) : (
              <View style={styles.folderRow}>
                {folders.map((folder) => (
                  <Pressable
                    key={folder.id}
                    style={styles.folderCard}
                    onPress={() => navigation.navigate('VaultFolder', { folderId: folder.id, title: folder.name })}
                  >
                    <Text style={styles.folderIcon}>📁{folder.is_locked ? ' 🔒' : ''}</Text>
                    <Text style={styles.folderName} numberOfLines={1}>
                      {folder.name}
                    </Text>
                    <Text style={styles.folderCount}>{folder.item_count} items</Text>
                  </Pressable>
                ))}
              </View>
            )}

            <View style={styles.actionsRow}>
              <Pressable style={styles.primaryBtn} onPress={() => navigation.navigate('VaultUpload')}>
                <Text style={styles.primaryBtnText}>＋ Add to Vault</Text>
              </Pressable>
              <Pressable style={styles.ghostBtn} onPress={() => navigation.navigate('VaultUpload')}>
                <Text style={styles.ghostBtnText}>New folder</Text>
              </Pressable>
            </View>

            <Text style={styles.sectionTitle}>Recent</Text>
            {loading && recent.length === 0 ? (
              <Text style={styles.empty}>Loading your vault…</Text>
            ) : null}
          </>
        }
        ListEmptyComponent={!loading ? <Text style={styles.empty}>Nothing here yet. Keep your first secret safe.</Text> : null}
        renderItem={({ item }) => (
          <Pressable
            style={styles.tile}
            onPress={() => navigation.navigate('VaultItemViewer', { itemId: item.id })}
          >
            <Text style={styles.tileIcon}>
              {item.has_thumbnail ? '🖼️' : VAULT_TYPE_ICONS[item.file_type] ?? '📦'}
              {item.is_locked ? ' 🔒' : ''}
            </Text>
            <Text style={styles.tileLabel} numberOfLines={1}>
              {item.title}
            </Text>
            <Text style={styles.tileMeta}>{formatBytes(item.file_size)}</Text>
          </Pressable>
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
  unlockBtn: {
    backgroundColor: colors.accent,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  unlockText: {
    color: '#06251D',
    fontWeight: '700',
  },
  lockBtn: {
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
  },
  lockText: {
    color: colors.textPrimary,
    fontWeight: '700',
  },
  statsRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginTop: spacing.lg,
  },
  statCard: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginHorizontal: 4,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  statValue: {
    color: colors.accent,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  statLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  folderRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
  },
  folderCard: {
    width: '48%',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  folderIcon: {
    fontSize: 22,
  },
  folderName: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
    marginTop: spacing.xs,
  },
  folderCount: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  actionsRow: {
    flexDirection: 'row',
    marginTop: spacing.md,
  },
  primaryBtn: {
    flex: 1,
    backgroundColor: colors.accent,
    borderRadius: radius.md,
    paddingVertical: spacing.md,
    alignItems: 'center',
    marginRight: spacing.sm,
  },
  primaryBtnText: {
    color: '#06251D',
    fontWeight: '700',
  },
  ghostBtn: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    paddingVertical: spacing.md,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  ghostBtnText: {
    color: colors.textPrimary,
    fontWeight: '600',
  },
  tile: {
    flex: 1,
    aspectRatio: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    margin: 4,
    padding: spacing.sm,
    alignItems: 'center',
    justifyContent: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  tileIcon: {
    fontSize: 24,
  },
  tileLabel: {
    color: colors.textPrimary,
    fontSize: 11,
    marginTop: spacing.xs,
    textAlign: 'center',
  },
  tileMeta: {
    color: colors.textSecondary,
    fontSize: 10,
  },
});
