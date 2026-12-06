import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  Pressable,
  RefreshControl,
  SectionList,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { CompositeScreenProps } from '@react-navigation/native';
import type { BottomTabScreenProps } from '@react-navigation/bottom-tabs';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { momentThumbnailUrl } from '../api/moments';
import AuthImage from '../components/AuthImage';
import MomentCard from '../components/MomentCard';
import BottomNav from '../components/BottomNav';
import Screen from '../components/Screen';
import { MainTabParamList, RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchHighlights, fetchMoments, loadMoreMoments } from '../store/slices/momentsSlice';
import { colors, radius, spacing, typography } from '../theme';
import { Moment } from '../types/moments';
import { formatMonthYear } from '../utils/date';

type Props = CompositeScreenProps<
  BottomTabScreenProps<MainTabParamList, 'Moments'>,
  NativeStackScreenProps<RootStackParamList>
>;

interface MomentSection {
  title: string;
  data: Moment[];
}

const FILTERS = [
  { key: 'timeline', label: 'All' },
  { key: 'milestone', label: 'Milestones' },
  { key: 'on_this_day', label: 'On this day' },
];

export default function MomentsListScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { moments, highlights, loading, loadingMore, hasMore } = useAppSelector((s) => s.moments);
  const [filter, setFilter] = useState('timeline');

  useEffect(() => {
    dispatch(fetchHighlights());
  }, [dispatch]);

  useEffect(() => {
    const today = new Date();
    const params =
      filter === 'on_this_day'
        ? { view: 'on_this_day', month: today.getMonth() + 1, day: today.getDate() }
        : filter === 'milestone'
          ? { view: 'milestone' }
          : { view: 'timeline' };
    dispatch(fetchMoments(params));
  }, [filter, dispatch]);

  const onRefresh = useCallback(() => {
    dispatch(fetchHighlights());
    dispatch(fetchMoments({ view: filter }));
  }, [dispatch, filter]);

  const sections = useMemo<MomentSection[]>(() => {
    const map = new Map<string, Moment[]>();
    for (const moment of moments) {
      const key = formatMonthYear(moment.memory_date);
      const arr = map.get(key) ?? [];
      arr.push(moment);
      map.set(key, arr);
    }
    return Array.from(map.entries()).map(([title, data]) => ({ title, data }));
  }, [moments]);

  const openMoment = useCallback(
    (moment: Moment) => navigation.navigate('MomentDetails', { momentId: moment.id }),
    [navigation],
  );

  const highlightItems = highlights.recent;

  return (
    <View style={styles.shell}>
      <Screen>
        {/* Header */}
      <View style={styles.header}>
        <View style={styles.headerLeft}>
          <Text style={styles.title}>Moments</Text>
          <Text style={styles.subtitle}>The moments between us.</Text>
        </View>
        <Pressable onPress={() => navigation.navigate('Collections')} style={styles.headerButton}>
          <Text style={styles.headerButtonText}>Albums</Text>
        </Pressable>
        <Pressable onPress={() => navigation.navigate('CreateMoment')} style={[styles.headerButton, styles.primaryButton]}>
          <Text style={styles.headerButtonText}>+ New</Text>
        </Pressable>
      </View>

      {/* Filter */}
      <View style={styles.filters}>
        {FILTERS.map((f) => (
          <Pressable
            key={f.key}
            onPress={() => setFilter(f.key)}
            style={[styles.filterChip, filter === f.key && styles.filterChipActive]}
          >
            <Text style={[styles.filterText, filter === f.key && styles.filterTextActive]}>{f.label}</Text>
          </Pressable>
        ))}
      </View>

      <SectionList
        sections={sections}
        keyExtractor={(item) => String(item.id)}
        renderItem={({ item }) => <MomentCard moment={item} onPress={openMoment} />}
        renderSectionHeader={({ section }) => <Text style={styles.sectionHeader}>{section.title}</Text>}
        stickySectionHeadersEnabled={false}
        ListHeaderComponent={
          filter === 'timeline' && highlightItems.length > 0 ? (
            <View style={styles.highlights}>
              <Text style={styles.highlightsTitle}>✨ Highlights</Text>
              <FlatList
                horizontal
                data={highlightItems}
                keyExtractor={(item) => `h-${item.id}`}
                showsHorizontalScrollIndicator={false}
                contentContainerStyle={styles.highlightsRow}
                renderItem={({ item }) => {
                  const cover = item.media.find((m) => m.thumbnail_url || m.media_type === 'image');
                  return (
                    <Pressable onPress={() => openMoment(item)} style={styles.highlightCard}>
                      {cover?.thumbnail_url ? (
                        <AuthImage source={{ uri: momentThumbnailUrl(cover) }} style={styles.highlightImage} resizeMode="cover" />
                      ) : (
                        <View style={[styles.highlightImage, styles.highlightPlaceholder]}>
                          <Text style={styles.highlightEmoji}>{item.is_milestone ? '⭐' : '💞'}</Text>
                        </View>
                      )}
                      <Text style={styles.highlightTitle} numberOfLines={1}>
                        {item.title || formatMonthYear(item.memory_date)}
                      </Text>
                    </Pressable>
                  );
                }}
              />
            </View>
          ) : null
        }
        ListEmptyComponent={
          loading ? (
            <ActivityIndicator color={colors.accent} style={styles.loader} />
          ) : (
            <View style={styles.empty}>
              <Text style={styles.emptyEmoji}>💞</Text>
              <Text style={styles.emptyTitle}>No memories yet</Text>
              <Text style={styles.emptyText}>Tap “+ New” to capture your first moment together.</Text>
            </View>
          )
        }
        ListFooterComponent={
          loadingMore ? <ActivityIndicator color={colors.accent} style={styles.loader} /> : null
        }
        onEndReached={() => {
          if (hasMore && !loadingMore && moments.length > 0) {
            dispatch(loadMoreMoments());
          }
        }}
        onEndReachedThreshold={0.4}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={onRefresh} tintColor={colors.accent} />}
        contentContainerStyle={styles.listContent}
      />
      </Screen>
      <BottomNav active="Moments" onNavigate={(tab) => navigation.navigate(tab)} />
    </View>
  );
}

const styles = StyleSheet.create({
  shell: {
    flex: 1,
    backgroundColor: '#07100c',
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: spacing.lg,
    marginBottom: spacing.md,
  },
  headerLeft: {
    flex: 1,
  },
  title: {
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
  },
  subtitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: 2,
  },
  headerButton: {
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    marginLeft: spacing.sm,
  },
  primaryButton: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  headerButtonText: {
    color: colors.textPrimary,
    fontWeight: '600',
    fontSize: 14,
  },
  filters: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginBottom: spacing.md,
  },
  filterChip: {
    paddingHorizontal: spacing.md,
    paddingVertical: 6,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
  },
  filterChipActive: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  filterText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  filterTextActive: {
    color: colors.white,
  },
  sectionHeader: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.sm,
    marginBottom: spacing.sm,
  },
  highlights: {
    marginBottom: spacing.md,
  },
  highlightsTitle: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginBottom: spacing.sm,
  },
  highlightsRow: {
    gap: spacing.sm,
  },
  highlightCard: {
    width: 120,
  },
  highlightImage: {
    width: 120,
    height: 120,
    borderRadius: radius.md,
  },
  highlightPlaceholder: {
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    justifyContent: 'center',
  },
  highlightEmoji: {
    fontSize: 34,
  },
  highlightTitle: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 4,
  },
  loader: {
    marginVertical: spacing.lg,
  },
  empty: {
    alignItems: 'center',
    paddingVertical: spacing.xl,
  },
  emptyEmoji: {
    fontSize: 40,
  },
  emptyTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.sm,
  },
  emptyText: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginTop: spacing.xs,
  },
  listContent: {
    paddingBottom: spacing.xl,
  },
});
