import React, { useEffect, useState } from 'react';
import { Alert, Pressable, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { createCollection, deleteCollection, fetchCollections } from '../store/slices/momentsSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Collections'>;

export default function CollectionsScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { collections } = useAppSelector((s) => s.moments);

  const [showForm, setShowForm] = useState(false);
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [creating, setCreating] = useState(false);

  useEffect(() => {
    dispatch(fetchCollections());
  }, [dispatch]);

  const create = async () => {
    if (!title.trim() || creating) {
      return;
    }
    setCreating(true);
    await dispatch(
      createCollection({ title: title.trim(), description: description.trim() || undefined }),
    );
    setCreating(false);
    setTitle('');
    setDescription('');
    setShowForm(false);
  };

  const remove = (collectionId: number, collectionTitle: string) => {
    Alert.alert(`Delete “${collectionTitle}”?`, 'The memories themselves are not deleted.', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: () => dispatch(deleteCollection(collectionId)) },
    ]);
  };

  return (
    <Screen scroll>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.title}>Collections</Text>
        <View style={styles.headerSpacer} />
      </View>

      {collections.length === 0 ? (
        <Text style={styles.emptyText}>No collections yet. Group your trips, birthdays and anniversaries.</Text>
      ) : (
        collections.map((collection) => (
          <Pressable
            key={collection.id}
            onPress={() => navigation.navigate('CollectionDetails', { collectionId: collection.id, title: collection.title })}
            style={styles.card}
          >
            <View style={styles.cardBody}>
              <Text style={styles.cardTitle}>{collection.title}</Text>
              {collection.description ? (
                <Text style={styles.cardDescription} numberOfLines={2}>
                  {collection.description}
                </Text>
              ) : null}
              <Text style={styles.cardMeta}>
                {collection.moment_count} memory{collection.moment_count === 1 ? '' : 'ies'}
              </Text>
            </View>
            <Pressable onPress={() => remove(collection.id, collection.title)} hitSlop={8} style={styles.remove}>
              <Text style={styles.removeText}>✕</Text>
            </Pressable>
          </Pressable>
        ))
      )}

      {showForm ? (
        <View style={styles.form}>
          <Text style={styles.sectionLabel}>New collection</Text>
          <AppTextInput value={title} onChangeText={setTitle} placeholder="Trips, Anniversaries…" maxLength={120} />
          <AppTextInput value={description} onChangeText={setDescription} placeholder="Description (optional)" maxLength={2000} />
          <AppButton title="Create collection" onPress={create} loading={creating} />
          <AppButton title="Cancel" onPress={() => setShowForm(false)} variant="ghost" />
        </View>
      ) : (
        <AppButton title="+ New collection" onPress={() => setShowForm(true)} variant="outline" />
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
  emptyText: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginVertical: spacing.xl,
  },
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
  },
  cardBody: {
    flex: 1,
  },
  cardTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  cardDescription: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  cardMeta: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '600',
    marginTop: 4,
  },
  remove: {
    padding: 8,
  },
  removeText: {
    color: colors.textSecondary,
    fontSize: 14,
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
