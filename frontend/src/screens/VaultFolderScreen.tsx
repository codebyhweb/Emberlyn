import React, { useCallback } from 'react';
import { FlatList, Pressable, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchVault } from '../store/slices/vaultSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatBytes, VAULT_TYPE_ICONS } from '../types/vault';

type Props = NativeStackScreenProps<RootStackParamList, 'VaultFolder'>;

export default function VaultFolderScreen({ navigation, route }: Props) {
  const { folderId, title } = route.params;
  const dispatch = useAppDispatch();
  const { items, loading } = useAppSelector((s) => s.vault);

  useFocusEffect(
    useCallback(() => {
      dispatch(fetchVault({ folder_id: folderId }));
    }, [dispatch, folderId]),
  );

  return (
    <Screen>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        numColumns={3}
        contentContainerStyle={styles.content}
        ListHeaderComponent={
          <>
            <Text style={styles.title}>📁 {title}</Text>
            <Text style={styles.subtitle}>Securely stored for you both.</Text>
            <Pressable style={styles.addBtn} onPress={() => navigation.navigate('VaultUpload')}>
              <Text style={styles.addBtnText}>＋ Add to this folder</Text>
            </Pressable>
          </>
        }
        ListEmptyComponent={
          !loading ? <Text style={styles.empty}>This folder is empty.</Text> : null
        }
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
  addBtn: {
    backgroundColor: colors.accent,
    borderRadius: radius.md,
    paddingVertical: spacing.md,
    alignItems: 'center',
    marginTop: spacing.lg,
    marginBottom: spacing.md,
  },
  addBtnText: {
    color: '#06251D',
    fontWeight: '700',
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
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
