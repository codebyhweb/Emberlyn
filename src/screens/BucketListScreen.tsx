import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { completeBucketItem, createBucketItem, fetchBucket } from '../store/slices/plannerSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatDay } from '../utils/date';

type Props = NativeStackScreenProps<RootStackParamList, 'BucketList'>;

export default function BucketListScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { bucketItems } = useAppSelector((s) => s.planner);

  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [targetDate, setTargetDate] = useState('');

  useEffect(() => {
    dispatch(fetchBucket());
  }, [dispatch]);

  const planned = bucketItems.filter((b) => b.status !== 'completed');
  const completed = bucketItems.filter((b) => b.status === 'completed');

  const addItem = async () => {
    if (!title.trim()) {
      return;
    }
    await dispatch(createBucketItem({ title: title.trim(), target_date: targetDate.trim() || undefined }));
    setTitle('');
    setTargetDate('');
    setShowForm(false);
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Bucket list</Text>
        <View style={styles.headerSpacer} />
      </View>

      <Text style={styles.sectionTitle}>Dreaming ✨</Text>
      {planned.length === 0 ? (
        <Text style={styles.empty}>Nothing planned yet. Add a dream together.</Text>
      ) : (
        planned.map((item) => (
          <View key={item.id} style={styles.itemRow}>
            <View style={styles.itemBody}>
              <Text style={styles.itemTitle}>{item.title}</Text>
              {item.target_date ? <Text style={styles.itemMeta}>By {formatDay(item.target_date)}</Text> : null}
            </View>
            <Pressable onPress={() => dispatch(completeBucketItem({ id: item.id }))} style={styles.completeButton}>
              <Text style={styles.completeText}>✓ Done</Text>
            </Pressable>
          </View>
        ))
      )}

      {completed.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Achieved 🏆</Text>
          {completed.map((item) => (
            <View key={item.id} style={[styles.itemRow, styles.itemDone]}>
              <Text style={[styles.itemTitle, styles.itemDoneText]}>{item.title}</Text>
              {item.completed_by_name ? (
                <Text style={styles.itemMeta}>completed by {item.completed_by_name}</Text>
              ) : null}
            </View>
          ))}
        </>
      ) : null}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New dream</Text>
          <AppTextInput value={title} onChangeText={setTitle} placeholder="Visit Paris, go skydiving…" />
          <AppTextInput value={targetDate} onChangeText={setTargetDate} placeholder="Target date (YYYY-MM-DD)" autoCapitalize="none" />
          <AppButton title="Add to bucket list" onPress={addItem} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New dream" onPress={() => setShowForm(true)} variant="outline" />
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.sm,
  },
  back: {
    width: 40,
    height: 40,
    alignItems: 'center',
    justifyContent: 'center',
  },
  backText: {
    color: colors.accent,
    fontSize: 34,
    fontWeight: '300',
    marginTop: -4,
  },
  title: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    textAlign: 'center',
  },
  headerSpacer: {
    width: 40,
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
    marginBottom: spacing.sm,
  },
  itemRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
    gap: spacing.md,
  },
  itemDone: {
    opacity: 0.7,
  },
  itemBody: {
    flex: 1,
  },
  itemTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  itemDoneText: {
    color: colors.textSecondary,
    textDecorationLine: 'line-through',
  },
  itemMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  completeButton: {
    backgroundColor: colors.accent,
    borderRadius: radius.md,
    paddingHorizontal: spacing.md,
    paddingVertical: 8,
  },
  completeText: {
    color: colors.white,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  form: {
    marginTop: spacing.lg,
  },
  sectionLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginBottom: spacing.xs,
  },
});
