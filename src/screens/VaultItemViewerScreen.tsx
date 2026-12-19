import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { fetchVaultBlob } from '../api/vault';
import TokenStorage from '../services/TokenStorage';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchVault, fetchPinStatus, updateVaultItem } from '../store/slices/vaultSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatBytes, VAULT_TYPE_ICONS } from '../types/vault';

type Props = NativeStackScreenProps<RootStackParamList, 'VaultItemViewer'>;

/**
 * Vault item viewer: decrypts on fetch (never loads from a public URL) and
 * shows the content in a secure in-app preview.
 */
export default function VaultItemViewerScreen({ navigation, route }: Props) {
  const { itemId } = route.params;
  const dispatch = useAppDispatch();
  const { items, unlocked } = useAppSelector((s) => s.vault);
  const item = items.find((i) => i.id === itemId);

  const [objectUrl, setObjectUrl] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [token, setToken] = useState<string | null>(null);

  useFocusEffect(
    useCallback(() => {
      dispatch(fetchVault({}));
      dispatch(fetchPinStatus());
    }, [dispatch]),
  );

  useEffect(() => {
    TokenStorage.getAccessToken().then(setToken);
  }, []);

  // When the item becomes available (or is locked), fetch + decrypt its blob.
  useEffect(() => {
    let active = true;
    if (!item || !unlocked) {
      return;
    }
    if (item.file_type !== 'image') {
      return; // non-image previews show metadata; streaming ready for future players
    }
    setLoading(true);
    setError(null);
    fetchVaultBlob(itemId, 'download').then((result) => {
      if (!active) return;
      setLoading(false);
      if (result) {
        setObjectUrl(URL.createObjectURL(result.blob));
      } else {
        setError('Could not decrypt this item.');
      }
    });
    return () => {
      active = false;
    };
  }, [item, unlocked, itemId]);

  const toggleLock = () => {
    dispatch(updateVaultItem({ id: itemId, payload: { is_locked: item?.is_locked ? 0 : 1 } }));
  };

  if (!item) {
    return (
      <Screen>
        <Text style={styles.empty}>Loading item…</Text>
      </Screen>
    );
  }

  return (
    <Screen scroll>
      <View style={styles.card}>
        <Text style={styles.title}>{item.title}</Text>
        {item.description ? <Text style={styles.description}>{item.description}</Text> : null}
        <View style={styles.metaRow}>
          <Text style={styles.meta}>{VAULT_TYPE_ICONS[item.file_type] ?? '📦'} {item.file_type}</Text>
          <Text style={styles.meta}>{formatBytes(item.file_size)}</Text>
          <Text style={styles.meta}>{item.is_locked ? '🔒 locked' : '🔓 unlocked'}</Text>
        </View>
        <Text style={styles.meta}>{item.created_at.slice(0, 10)} · by {item.user_name ?? 'partner'}</Text>
      </View>

      {item.file_type === 'image' ? (
        unlocked ? (
          <View style={styles.preview}>
            {loading ? <ActivityIndicator color={colors.accent} /> : null}
            {objectUrl ? (
              <Image source={{ uri: objectUrl, headers: token ? { Authorization: `Bearer ${token}` } : undefined }} style={styles.image} resizeMode="contain" />
            ) : null}
            {error ? <Text style={styles.error}>{error}</Text> : null}
          </View>
        ) : (
          <Pressable style={styles.lockedCard} onPress={() => navigation.navigate('VaultUnlock')}>
            <Text style={styles.lockedIcon}>🔒</Text>
            <Text style={styles.lockedText}>Unlock the Vault to view this item</Text>
          </Pressable>
        )
      ) : (
        <View style={styles.lockedCard}>
          <Text style={styles.lockedIcon}>{VAULT_TYPE_ICONS[item.file_type] ?? '📦'}</Text>
          <Text style={styles.lockedText}>
            {item.file_type === 'video'
              ? 'Video preview needs the media player (coming with the player module).'
              : item.file_type === 'audio'
              ? 'Audio playback needs the audio player (coming with the player module).'
              : 'Preview for this type is available in-app with the document viewer.'}
          </Text>
        </View>
      )}

      <View style={styles.actions}>
        <Pressable style={styles.btn} onPress={toggleLock}>
          <Text style={styles.btnText}>{item.is_locked ? 'Unlock item' : 'Lock item'}</Text>
        </Pressable>
        <Pressable style={[styles.btn, styles.dangerBtn]} onPress={() => navigation.goBack()}>
          <Text style={styles.btnText}>Back</Text>
        </Pressable>
      </View>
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
    padding: spacing.md,
    marginTop: spacing.lg,
    borderWidth: 1,
    borderColor: colors.border,
  },
  title: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  description: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.sm,
  },
  metaRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    marginTop: spacing.md,
  },
  meta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginRight: spacing.md,
    marginBottom: spacing.xs,
    textTransform: 'capitalize',
  },
  preview: {
    marginTop: spacing.md,
    backgroundColor: '#000',
    borderRadius: radius.md,
    overflow: 'hidden',
    height: 300,
    alignItems: 'center',
    justifyContent: 'center',
  },
  image: {
    width: '100%',
    height: '100%',
  },
  lockedCard: {
    marginTop: spacing.md,
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.md,
    padding: spacing.lg,
    alignItems: 'center',
  },
  lockedIcon: {
    fontSize: 32,
  },
  lockedText: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginTop: spacing.sm,
  },
  error: {
    color: colors.danger,
    fontSize: typography.caption,
  },
  actions: {
    flexDirection: 'row',
    marginTop: spacing.lg,
  },
  btn: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    paddingVertical: spacing.md,
    alignItems: 'center',
    marginHorizontal: 4,
    borderWidth: 1,
    borderColor: colors.border,
  },
  dangerBtn: {
    borderColor: colors.border,
  },
  btnText: {
    color: colors.textPrimary,
    fontWeight: '600',
  },
});
