import React, { useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Switch, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { pickImages } from '../services/UploadService';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createMoment, uploadMedia } from '../store/slices/momentsSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'CreateMoment'>;

interface PickedAsset {
  uri: string;
  name: string;
  type: string;
}

function todayString(): string {
  const d = new Date();
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const dd = String(d.getDate()).padStart(2, '0');
  return `${d.getFullYear()}-${mm}-${dd}`;
}

export default function CreateMomentScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();

  const [title, setTitle] = useState('');
  const [caption, setCaption] = useState('');
  const [memoryDate, setMemoryDate] = useState(todayString());
  const [locationName, setLocationName] = useState('');
  const [isMilestone, setIsMilestone] = useState(false);
  const [assets, setAssets] = useState<PickedAsset[]>([]);
  const [creating, setCreating] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const pickPhotos = async () => {
    const picked = await pickImages();
    if (picked) {
      setAssets((prev) => [...prev, ...picked]);
    }
  };

  const removeAsset = (index: number) => {
    setAssets((prev) => prev.filter((_, i) => i !== index));
  };

  const submit = async () => {
    if (creating) {
      return;
    }
    if (!title.trim() && assets.length === 0) {
      setError('Add a title or at least one photo.');
      return;
    }
    setCreating(true);
    setError(null);
    try {
      const result = await dispatch(
        createMoment({
          title: title.trim(),
          caption: caption.trim() || null,
          memory_date: memoryDate,
          location_name: locationName.trim() || null,
          is_milestone: isMilestone,
        }),
      );
      if (createMoment.rejected.match(result)) {
        setError(typeof result.payload === 'string' ? result.payload : 'Could not create the memory.');
        return;
      }
      const moment = result.payload;
      for (let i = 0; i < assets.length; i++) {
        await dispatch(uploadMedia({ momentId: moment.id, file: assets[i], sortOrder: i }));
      }
      navigation.goBack();
    } finally {
      setCreating(false);
    }
  };

  return (
    <Screen scroll keyboard>
      <Text style={styles.title}>New memory</Text>
      <Text style={styles.subtitle}>Capture a moment you never want to forget.</Text>

      <AppTextInput label="Title" value={title} onChangeText={setTitle} placeholder="Beach date, anniversary…" maxLength={120} />
      <AppTextInput
        label="Caption"
        value={caption}
        onChangeText={setCaption}
        placeholder="What made this moment special?"
        multiline
        maxLength={5000}
        style={styles.captionInput}
      />
      <View style={styles.row}>
        <View style={styles.rowItem}>
          <AppTextInput label="Date (YYYY-MM-DD)" value={memoryDate} onChangeText={setMemoryDate} placeholder="2026-05-02" autoCapitalize="none" />
        </View>
        <View style={styles.rowItem}>
          <AppTextInput label="Location" value={locationName} onChangeText={setLocationName} placeholder="Santa Monica" />
        </View>
      </View>

      <View style={styles.switchRow}>
        <View style={styles.switchText}>
          <Text style={styles.switchLabel}>Milestone</Text>
          <Text style={styles.switchHint}>Tag this memory as a milestone</Text>
        </View>
        <Switch value={isMilestone} onValueChange={setIsMilestone} trackColor={{ true: colors.accent }} thumbColor={colors.white} />
      </View>

      {/* Media */}
      <Text style={styles.sectionLabel}>Photos</Text>
      <Pressable onPress={pickPhotos} style={styles.picker}>
        <Text style={styles.pickerText}>+ Add photos</Text>
      </Pressable>
      {assets.length > 0 ? (
        <View style={styles.assets}>
          {assets.map((asset, index) => (
            <View key={`${asset.uri}-${index}`} style={styles.asset}>
              <Pressable onPress={() => removeAsset(index)} style={styles.removeAsset} hitSlop={6}>
                <Text style={styles.removeAssetText}>✕</Text>
              </Pressable>
              <View style={styles.assetPlaceholder}>
                <Text style={styles.assetEmoji}>🖼️</Text>
              </View>
            </View>
          ))}
        </View>
      ) : null}

      {error ? <Text style={styles.error}>{error}</Text> : null}

      <AppButton title={creating ? 'Saving…' : 'Save memory'} onPress={submit} loading={creating} />
      {creating ? <ActivityIndicator color={colors.accent} style={styles.loader} /> : null}
      <AppButton title="Cancel" onPress={() => navigation.goBack()} variant="ghost" disabled={creating} />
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
  captionInput: {
    minHeight: 90,
    textAlignVertical: 'top',
  },
  row: {
    flexDirection: 'row',
    gap: spacing.sm,
  },
  rowItem: {
    flex: 1,
  },
  switchRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginVertical: spacing.sm,
  },
  switchText: {
    flex: 1,
  },
  switchLabel: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  switchHint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  sectionLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginTop: spacing.sm,
    marginBottom: spacing.xs,
  },
  picker: {
    borderWidth: 1,
    borderColor: colors.border,
    borderStyle: 'dashed',
    borderRadius: radius.md,
    paddingVertical: spacing.lg,
    alignItems: 'center',
  },
  pickerText: {
    color: colors.accent,
    fontSize: typography.body,
    fontWeight: '600',
  },
  assets: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  asset: {
    width: 84,
    height: 84,
  },
  assetPlaceholder: {
    width: 84,
    height: 84,
    borderRadius: radius.sm,
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    justifyContent: 'center',
  },
  assetEmoji: {
    fontSize: 30,
  },
  removeAsset: {
    position: 'absolute',
    top: -6,
    right: -6,
    zIndex: 2,
    width: 22,
    height: 22,
    borderRadius: 11,
    backgroundColor: colors.danger,
    alignItems: 'center',
    justifyContent: 'center',
  },
  removeAssetText: {
    color: colors.white,
    fontSize: 11,
    fontWeight: '700',
  },
  error: {
    color: colors.danger,
    fontSize: typography.caption,
    textAlign: 'center',
    marginVertical: spacing.sm,
  },
  loader: {
    marginVertical: spacing.sm,
  },
});
