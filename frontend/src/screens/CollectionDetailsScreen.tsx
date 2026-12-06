import React, { useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Pressable, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { collectionsApi } from '../api/moments';
import MomentCard from '../components/MomentCard';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { removeFromCollection } from '../store/slices/momentsSlice';
import { colors, radius, spacing, typography } from '../theme';
import { Moment, MomentCollection } from '../types/moments';

type Props = NativeStackScreenProps<RootStackParamList, 'CollectionDetails'>;

export default function CollectionDetailsScreen({ navigation, route }: Props) {
  const { collectionId, title } = route.params;
  const dispatch = useAppDispatch();
  const { user } = useAppSelector((s) => s.auth);

  const [collection, setCollection] = useState<MomentCollection | null>(null);
  const [moments, setMoments] = useState<Moment[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    collectionsApi
      .details(collectionId)
      .then((res) => {
        setCollection(res.collection);
        setMoments(res.moments);
      })
      .finally(() => setLoading(false));
  }, [collectionId]);

  const removeFromHere = (moment: Moment) => {
    dispatch(removeFromCollection({ collectionId, momentId: moment.id }));
    setMoments((prev) => prev.filter((m) => m.id !== moment.id));
  };

  return (
    <Screen>
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <View style={styles.headerInfo}>
          <Text style={styles.title}>{title}</Text>
          {collection ? (
            <Text style={styles.meta}>
              {collection.moment_count} memory{collection.moment_count === 1 ? '' : 'ies'}
              {collection.description ? ` · ${collection.description}` : ''}
            </Text>
          ) : null}
        </View>
      </View>

      {loading ? (
        <ActivityIndicator color={colors.accent} style={styles.loader} />
      ) : moments.length === 0 ? (
        <Text style={styles.emptyText}>No memories in this collection yet.</Text>
      ) : (
        <FlatList
          data={moments}
          keyExtractor={(item) => String(item.id)}
          renderItem={({ item }) => (
            <View>
              <MomentCard moment={item} onPress={(m) => navigation.navigate('MomentDetails', { momentId: m.id })} />
              {user ? (
                <Pressable onPress={() => removeFromHere(item)} style={styles.removeRow}>
                  <Text style={styles.removeText}>Remove from collection</Text>
                </Pressable>
              ) : null}
            </View>
          )}
          contentContainerStyle={styles.listContent}
        />
      )}
    </Screen>
  );
}

const styles = StyleSheet.create({
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.sm,
    marginBottom: spacing.md,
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
  headerInfo: {
    flex: 1,
    marginLeft: spacing.xs,
  },
  title: {
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
  },
  meta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  loader: {
    marginTop: spacing.xl,
  },
  emptyText: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginTop: spacing.xl,
  },
  removeRow: {
    alignItems: 'center',
    paddingVertical: spacing.sm,
    marginBottom: spacing.sm,
    backgroundColor: colors.surface,
    borderRadius: radius.sm,
  },
  removeText: {
    color: colors.danger,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  listContent: {
    paddingBottom: spacing.xl,
  },
});
