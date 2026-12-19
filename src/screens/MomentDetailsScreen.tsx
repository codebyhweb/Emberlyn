import React, { useEffect, useState } from 'react';
import {
  Alert,
  FlatList,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  View,
} from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { momentMediaUrl } from '../api/moments';
import AuthImage from '../components/AuthImage';
import AppButton from '../components/AppButton';
import AppTextInput from '../components/AppTextInput';
import CommentItem from '../components/CommentItem';
import ReactionBar from '../components/ReactionBar';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import {
  addComment,
  addToCollection,
  deleteComment,
  deleteMoment,
  fetchMomentDetails,
  removeFromCollection,
  toggleReaction,
  updateMoment,
} from '../store/slices/momentsSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatDay } from '../utils/date';

type Props = NativeStackScreenProps<RootStackParamList, 'MomentDetails'>;

export default function MomentDetailsScreen({ navigation, route }: Props) {
  const { momentId } = route.params;
  const dispatch = useAppDispatch();
  const { currentMoment: moment, comments, collections } = useAppSelector((s) => s.moments);
  const { user } = useAppSelector((s) => s.auth);

  const [commentDraft, setCommentDraft] = useState('');
  const [galleryIndex, setGalleryIndex] = useState(0);

  useEffect(() => {
    dispatch(fetchMomentDetails(momentId));
  }, [momentId, dispatch]);

  if (!moment) {
    return (
      <Screen>
        <Text style={styles.loadingText}>Loading memory…</Text>
      </Screen>
    );
  }

  const myId = user?.id;
  const media = moment.media;
  const galleryItems = media.length > 0 ? media : null;

  const handleReact = (reaction: string) => {
    dispatch(toggleReaction({ momentId: moment.id, reactionType: reaction }));
  };

  const handleAddComment = () => {
    const text = commentDraft.trim();
    if (!text) {
      return;
    }
    dispatch(addComment({ momentId: moment.id, comment: text }));
    setCommentDraft('');
  };

  const handleDelete = () => {
    Alert.alert('Delete this memory?', 'This cannot be undone.', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Delete',
        style: 'destructive',
        onPress: async () => {
          await dispatch(deleteMoment(moment.id));
          navigation.goBack();
        },
      },
    ]);
  };

  const toggleCollection = (collectionId: number) => {
    const isIn = moment.collections.some((c) => c.id === collectionId);
    if (isIn) {
      dispatch(removeFromCollection({ collectionId, momentId: moment.id }));
    } else {
      dispatch(addToCollection({ collectionId, momentId: moment.id }));
    }
  };

  return (
    <Screen scroll>
      {/* Header */}
      <View style={styles.header}>
        <Pressable onPress={() => navigation.goBack()} hitSlop={12} style={styles.back}>
          <Text style={styles.backText}>‹</Text>
        </Pressable>
        <Text style={styles.headerTitle}>Memory</Text>
        <View style={styles.headerSpacer} />
      </View>

      {/* Gallery */}
      {galleryItems ? (
        <View style={styles.galleryWrap}>
          <FlatList
            horizontal
            pagingEnabled
            data={galleryItems}
            keyExtractor={(item) => String(item.id)}
            onMomentumScrollEnd={(e) => {
              const index = Math.round(e.nativeEvent.contentOffset.x / e.nativeEvent.layoutMeasurement.width);
              setGalleryIndex(index);
            }}
            showsHorizontalScrollIndicator={false}
            renderItem={({ item }) => (
              <View style={styles.galleryPage}>
                {item.media_type === 'image' ? (
                  <AuthImage source={{ uri: momentMediaUrl(item) }} style={styles.galleryImage} resizeMode="contain" />
                ) : (
                  <View style={[styles.galleryImage, styles.galleryPlaceholder]}>
                    <Text style={styles.galleryEmoji}>{item.media_type === 'video' ? '🎬' : '🎙️'}</Text>
                    <Text style={styles.galleryHint}>
                      {item.media_type === 'video' ? 'Video' : 'Voice note'}
                    </Text>
                  </View>
                )}
              </View>
            )}
          />
          {galleryItems.length > 1 ? (
            <View style={styles.dots}>
              {galleryItems.map((item, i) => (
                <View key={item.id} style={[styles.dot, i === galleryIndex && styles.dotActive]} />
              ))}
            </View>
          ) : null}
        </View>
      ) : null}

      {/* Body */}
      <View style={styles.body}>
        {moment.is_milestone ? (
          <View style={styles.milestoneBadge}>
            <Text style={styles.milestoneText}>⭐ Milestone</Text>
          </View>
        ) : null}
        {moment.title ? <Text style={styles.title}>{moment.title}</Text> : null}
        {moment.caption ? <Text style={styles.caption}>{moment.caption}</Text> : null}
        <Text style={styles.meta}>
          {formatDay(moment.memory_date)}
          {moment.location_name ? ` · 📍 ${moment.location_name}` : ''}
        </Text>

        {/* Milestone toggle */}
        <View style={styles.switchRow}>
          <Text style={styles.switchLabel}>Milestone</Text>
          <Switch
            value={moment.is_milestone}
            onValueChange={(value) => dispatch(updateMoment({ id: moment.id, payload: { is_milestone: value } }))}
            trackColor={{ true: colors.accent }}
            thumbColor={colors.white}
          />
        </View>

        {/* Reactions */}
        <Text style={styles.sectionLabel}>Reactions</Text>
        <ReactionBar selected={moment.my_reaction} onSelect={handleReact} />
        <View style={styles.reactionSummary}>
          <Text style={styles.reactionCount}>{moment.reaction_count} reaction(s)</Text>
          {moment.reactions && moment.reactions.length > 0 ? (
            <Text style={styles.reactionList} numberOfLines={1}>
              {moment.reactions.map((r) => `${r.user_name ?? 'Partner'} ${r.reaction_type}`).join('  ·  ')}
            </Text>
          ) : null}
        </View>

        {/* Collections */}
        <Text style={styles.sectionLabel}>Collections</Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.collectionRow}>
          {collections.map((collection) => {
            const isIn = moment.collections.some((c) => c.id === collection.id);
            return (
              <Pressable
                key={collection.id}
                onPress={() => toggleCollection(collection.id)}
                style={[styles.collectionChip, isIn && styles.collectionChipActive]}
              >
                <Text style={[styles.collectionChipText, isIn && styles.collectionChipTextActive]}>
                  {isIn ? '✓ ' : '+ '}
                  {collection.title}
                </Text>
              </Pressable>
            );
          })}
        </ScrollView>

        {/* Comments */}
        <Text style={styles.sectionLabel}>Comments ({comments.length})</Text>
        {comments.map((comment) => (
          <CommentItem
            key={comment.id}
            comment={comment}
            isMine={myId != null && comment.user_id === myId}
            onDelete={(c) => dispatch(deleteComment({ momentId: moment.id, commentId: c.id }))}
          />
        ))}
        {comments.length === 0 ? <Text style={styles.emptyText}>No comments yet. Say something sweet 💬</Text> : null}

        <View style={styles.commentInputRow}>
          <AppTextInput
            value={commentDraft}
            onChangeText={setCommentDraft}
            placeholder="Add a comment…"
            style={styles.commentInput}
          />
          <AppButton title="Send" onPress={handleAddComment} style={styles.commentSend} />
        </View>

        {/* Danger zone */}
        <AppButton title="Delete memory" onPress={handleDelete} variant="ghost" style={styles.deleteButton} />
      </View>
    </Screen>
  );
}

const styles = StyleSheet.create({
  loadingText: {
    color: colors.textSecondary,
    fontSize: typography.body,
    textAlign: 'center',
    marginTop: spacing.xl,
  },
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
  headerTitle: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    textAlign: 'center',
  },
  headerSpacer: {
    width: 40,
  },
  galleryWrap: {
    marginTop: spacing.sm,
  },
  galleryPage: {
    width: 350,
  },
  galleryImage: {
    width: 350,
    height: 300,
    borderRadius: radius.md,
  },
  galleryPlaceholder: {
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    justifyContent: 'center',
  },
  galleryEmoji: {
    fontSize: 48,
  },
  galleryHint: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.sm,
  },
  dots: {
    flexDirection: 'row',
    justifyContent: 'center',
    gap: 6,
    marginTop: spacing.sm,
  },
  dot: {
    width: 6,
    height: 6,
    borderRadius: 3,
    backgroundColor: colors.border,
  },
  dotActive: {
    backgroundColor: colors.accent,
  },
  body: {
    marginTop: spacing.md,
  },
  milestoneBadge: {
    alignSelf: 'flex-start',
    backgroundColor: colors.accentSoft,
    borderRadius: radius.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: 2,
    marginBottom: spacing.xs,
  },
  milestoneText: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  title: {
    color: colors.textPrimary,
    fontSize: 24,
    fontWeight: '700',
  },
  caption: {
    color: colors.textPrimary,
    fontSize: typography.body,
    lineHeight: 23,
    marginTop: spacing.sm,
  },
  meta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.xs,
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
    marginTop: spacing.lg,
  },
  switchLabel: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  sectionLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  reactionSummary: {
    marginTop: spacing.xs,
  },
  reactionCount: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  reactionList: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  collectionRow: {
    gap: spacing.sm,
  },
  collectionChip: {
    paddingHorizontal: spacing.md,
    paddingVertical: 8,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
  },
  collectionChipActive: {
    borderColor: colors.accent,
    backgroundColor: colors.accentSoft,
  },
  collectionChipText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  collectionChipTextActive: {
    color: colors.accent,
  },
  emptyText: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  commentInputRow: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.sm,
    marginTop: spacing.sm,
  },
  commentInput: {
    flex: 1,
  },
  commentSend: {
    minHeight: 48,
    marginVertical: spacing.sm,
    paddingHorizontal: spacing.md,
  },
  deleteButton: {
    marginTop: spacing.lg,
  },
});
