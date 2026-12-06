import React, { useCallback, useState } from 'react';
import { Alert, Pressable, StyleSheet, Text, View } from 'react-native';
import { CompositeScreenProps } from '@react-navigation/native';
import type { BottomTabScreenProps } from '@react-navigation/bottom-tabs';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import AppButton from '../components/AppButton';
import Screen from '../components/Screen';
import BottomNav from '../components/BottomNav';
import { useChatPolling } from '../hooks/useChatPolling';
import { MainTabParamList, RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { initChat } from '../store/slices/chatSlice';
import { colors, radius, spacing, typography } from '../theme';
import { formatListTime } from '../utils/date';

type Props = CompositeScreenProps<
  BottomTabScreenProps<MainTabParamList, 'Chat'>,
  NativeStackScreenProps<RootStackParamList>
>;

/**
 * Chat list — optimized for a couple: exactly one conversation.
 */
export default function ChatListScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { partner } = useAppSelector((s) => s.auth);
  const { messages, unreadCount, partnerTyping, initialized } = useAppSelector((s) => s.chat);

  const partnerId = partner?.id;

  // Keep the conversation preview fresh while this screen is visible.
  useChatPolling(4000);

  const [needsInit, setNeedsInit] = useState(true);

  React.useEffect(() => {
    if (needsInit && partnerId) {
      setNeedsInit(false);
      dispatch(initChat(partnerId));
    }
  }, [needsInit, partnerId, dispatch]);

  React.useEffect(() => {
    const unsubscribe = navigation.addListener('focus', () => {
      if (partnerId) {
        dispatch(initChat(partnerId));
      }
    });
    return unsubscribe;
  }, [navigation, partnerId, dispatch]);

  const lastMessage = messages[messages.length - 1];

  const openChat = useCallback(() => {
    navigation.navigate('Chat');
  }, [navigation]);

  const previewText = (() => {
    if (!lastMessage) {
      return partner ? 'Say hello to your partner 💬' : '';
    }
    const prefix = lastMessage.sender_id === partnerId ? '' : 'You: ';
    switch (lastMessage.type) {
      case 'image':
        return `${prefix}📷 Photo`;
      case 'video':
        return `${prefix}🎬 Video`;
      case 'voice':
        return `${prefix}🎙️ Voice note`;
      case 'file':
        return `${prefix}📄 ${lastMessage.content || 'File'}`;
      default:
        return `${prefix}${lastMessage.content}`;
    }
  })();

  if (!partner) {
    return (
      <View style={styles.shell}>
        <Screen>
          <Text style={styles.title}>Chat</Text>
          <Text style={styles.subtitle}>Pair with your partner to start chatting.</Text>
        </Screen>
        <BottomNav active="Chat" onNavigate={(tab) => navigation.navigate(tab)} />
      </View>
    );
  }

  return (
    <View style={styles.shell}>
      <Screen>
        <Text style={styles.title}>Chat</Text>
        <Text style={styles.subtitle}>The moments between us.</Text>

      <Pressable onPress={openChat} style={styles.card}>
        <View style={styles.avatar}>
          <Text style={styles.avatarText}>{partner.name.charAt(0).toUpperCase()}</Text>
        </View>
        <View style={styles.cardBody}>
          <View style={styles.cardTop}>
            <Text style={styles.name}>{partner.name}</Text>
            {lastMessage ? (
              <Text style={styles.time}>{formatListTime(lastMessage.created_at)}</Text>
            ) : null}
          </View>
          <View style={styles.cardBottom}>
            <Text numberOfLines={1} style={[styles.preview, partnerTyping && styles.previewTyping]}>
              {partnerTyping ? 'typing…' : previewText}
            </Text>
            {unreadCount > 0 ? (
              <View style={styles.badge}>
                <Text style={styles.badgeText}>{unreadCount}</Text>
              </View>
            ) : null}
          </View>
        </View>
      </Pressable>

      {!initialized ? (
        <Text style={styles.hint}>Syncing messages…</Text>
      ) : null}

      <AppButton title="Open conversation" onPress={openChat} />
      </Screen>
      <BottomNav active="Chat" onNavigate={(tab) => navigation.navigate(tab)} />
    </View>
  );
}

const styles = StyleSheet.create({
  shell: {
    flex: 1,
    backgroundColor: '#07100c',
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
    marginBottom: spacing.lg,
  },
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.lg,
  },
  avatar: {
    width: 52,
    height: 52,
    borderRadius: radius.pill,
    backgroundColor: colors.accentSoft,
    alignItems: 'center',
    justifyContent: 'center',
    marginRight: spacing.md,
  },
  avatarText: {
    color: colors.accent,
    fontSize: 22,
    fontWeight: '800',
  },
  cardBody: {
    flex: 1,
  },
  cardTop: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  cardBottom: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 2,
  },
  name: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '700',
  },
  time: {
    color: colors.textSecondary,
    fontSize: 12,
  },
  preview: {
    flex: 1,
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginRight: spacing.sm,
  },
  previewTyping: {
    color: colors.accent,
    fontStyle: 'italic',
  },
  badge: {
    minWidth: 22,
    height: 22,
    borderRadius: radius.pill,
    backgroundColor: colors.accent,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 6,
  },
  badgeText: {
    color: colors.white,
    fontSize: 12,
    fontWeight: '700',
  },
  hint: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    textAlign: 'center',
    marginBottom: spacing.md,
  },
});
