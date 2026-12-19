import React, { useState } from 'react';
import { Image, Pressable, StyleSheet, Switch, Text, View } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { uploadVaultItem } from '../store/slices/vaultSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'VaultUpload'>;

interface PickedFile {
  uri: string;
  name: string;
  type: string;
  kind: 'image' | 'video';
}

export default function VaultUploadScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { folders, uploading } = useAppSelector((s) => s.vault);

  const [picked, setPicked] = useState<PickedFile | null>(null);
  const [title, setTitle] = useState('');
  const [folderId, setFolderId] = useState<number>(0);
  const [locked, setLocked] = useState(false);

  const pickFile = async (kind: 'image' | 'video') => {
    const permission = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!permission.granted) {
      return;
    }
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: kind === 'image' ? ['images'] : ['videos'],
      quality: 0.7,
      allowsEditing: kind === 'image',
    });
    if (result.canceled || result.assets.length === 0) {
      return;
    }
    const asset = result.assets[0];
    setPicked({
      uri: asset.uri,
      name: asset.fileName ?? `${kind}-${Date.now()}.${kind === 'image' ? 'jpg' : 'mp4'}`,
      type: asset.mimeType ?? (kind === 'image' ? 'image/jpeg' : 'video/mp4'),
      kind,
    });
  };

  const handleUpload = async () => {
    if (!picked || !title.trim() || uploading) {
      return;
    }
    const form = new FormData();
    form.append('file', { uri: picked.uri, name: picked.name, type: picked.type } as unknown as Blob);
    form.append('title', title.trim());
    form.append('is_locked', locked ? '1' : '0');
    if (folderId > 0) {
      form.append('folder_id', String(folderId));
    }
    const result = await dispatch(uploadVaultItem(form));
    if (uploadVaultItem.fulfilled.match(result)) {
      navigation.goBack();
    }
  };

  return (
    <Screen scroll keyboard>
      <Text style={styles.title}>Add to Vault</Text>
      <Text style={styles.subtitle}>Encrypted before it touches the server.</Text>

      {/* Picker */}
      <View style={styles.pickerRow}>
        <Pressable style={styles.pickBtn} onPress={() => pickFile('image')}>
          <Text style={styles.pickIcon}>🖼️</Text>
          <Text style={styles.pickText}>Image</Text>
        </Pressable>
        <Pressable style={styles.pickBtn} onPress={() => pickFile('video')}>
          <Text style={styles.pickIcon}>🎬</Text>
          <Text style={styles.pickText}>Video</Text>
        </Pressable>
      </View>

      {picked ? (
        <View style={styles.previewCard}>
          {picked.kind === 'image' ? (
            <Image source={{ uri: picked.uri }} style={styles.preview} />
          ) : (
            <View style={[styles.preview, styles.videoPreview]}>
              <Text style={styles.videoIcon}>🎬</Text>
            </View>
          )}
          <Text style={styles.previewName} numberOfLines={1}>
            {picked.name}
          </Text>
        </View>
      ) : (
        <View style={styles.previewCard}>
          <Text style={styles.previewHint}>Pick an image or video to secure it.</Text>
        </View>
      )}

      <AppTextInput label="Title" value={title} onChangeText={setTitle} placeholder="A private memory" />

      {/* Folder picker */}
      {folders.length > 0 ? (
        <>
          <Text style={styles.label}>Folder</Text>
          <View style={styles.folderRow}>
            <Pressable
              style={[styles.folderChip, folderId === 0 && styles.folderChipActive]}
              onPress={() => setFolderId(0)}
            >
              <Text style={[styles.folderText, folderId === 0 && styles.folderTextActive]}>No folder</Text>
            </Pressable>
            {folders.map((folder) => (
              <Pressable
                key={folder.id}
                style={[styles.folderChip, folderId === folder.id && styles.folderChipActive]}
                onPress={() => setFolderId(folder.id)}
              >
                <Text style={[styles.folderText, folderId === folder.id && styles.folderTextActive]}>
                  {folder.is_locked ? '🔒 ' : ''}
                  {folder.name}
                </Text>
              </Pressable>
            ))}
          </View>
        </>
      ) : null}

      {/* Lock toggle */}
      <View style={styles.lockRow}>
        <View style={styles.lockTextWrap}>
          <Text style={styles.lockLabel}>Lock this item</Text>
          <Text style={styles.lockHint}>Requires the Vault PIN to view</Text>
        </View>
        <Switch
          value={locked}
          onValueChange={setLocked}
          trackColor={{ false: colors.border, true: colors.accent }}
          thumbColor={locked ? '#06251D' : colors.textSecondary}
        />
      </View>

      <AppButton
        title={uploading ? 'Encrypting & securing…' : 'Secure in Vault'}
        onPress={handleUpload}
        disabled={!picked || !title.trim() || uploading}
      />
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
  pickerRow: {
    flexDirection: 'row',
    marginTop: spacing.lg,
  },
  pickBtn: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    alignItems: 'center',
    marginHorizontal: 4,
    borderWidth: 1,
    borderColor: colors.border,
  },
  pickIcon: {
    fontSize: 24,
  },
  pickText: {
    color: colors.textPrimary,
    fontWeight: '600',
    marginTop: spacing.xs,
  },
  previewCard: {
    marginTop: spacing.md,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    alignItems: 'center',
    borderWidth: 1,
    borderColor: colors.border,
  },
  preview: {
    width: 160,
    height: 160,
    borderRadius: radius.sm,
  },
  videoPreview: {
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    justifyContent: 'center',
  },
  videoIcon: {
    fontSize: 40,
  },
  previewName: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.sm,
  },
  previewHint: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  label: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.md,
    marginBottom: spacing.xs,
    fontWeight: '600',
  },
  folderRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
  },
  folderChip: {
    backgroundColor: colors.surface,
    borderRadius: radius.pill,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    marginRight: spacing.sm,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  folderChipActive: {
    backgroundColor: colors.accentSoft,
    borderColor: colors.accent,
  },
  folderText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  folderTextActive: {
    color: colors.accent,
    fontWeight: '700',
  },
  lockRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginVertical: spacing.md,
    borderWidth: 1,
    borderColor: colors.border,
  },
  lockTextWrap: {
    flex: 1,
  },
  lockLabel: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  lockHint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
});
