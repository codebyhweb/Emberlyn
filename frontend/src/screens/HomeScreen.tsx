import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  StyleSheet,
  View,
  Text,
  ScrollView,
  TouchableOpacity,
  Pressable,
  RefreshControl,
  Animated,
  StatusBar,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { LinearGradient } from 'expo-linear-gradient';
import BottomNav from '../components/BottomNav';
import { useFocusEffect } from '@react-navigation/native';
import type { CompositeScreenProps } from '@react-navigation/native';
import type { BottomTabScreenProps } from '@react-navigation/bottom-tabs';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { MainTabParamList, RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchToday, fetchScore, fetchInsights as fetchWellnessInsights } from '../store/slices/wellnessSlice';
import { fetchInsights as fetchAIInsights } from '../store/slices/aiSlice';
import { fetchHighlights } from '../store/slices/momentsSlice';
import { fetchGoals } from '../store/slices/plannerSlice';
import { showToast } from '../store/slices/uiSlice';
import { colors } from '../theme';

type Props = CompositeScreenProps<
  BottomTabScreenProps<MainTabParamList, 'Home'>,
  NativeStackScreenProps<RootStackParamList>
>;

const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const formatToday = () => {
  const d = new Date();
  return `${WEEKDAYS[d.getDay()]} · ${MONTHS[d.getMonth()]} ${d.getDate()}`;
};

const greetingForHour = () => {
  const h = new Date().getHours();
  if (h < 5) return 'Night, you two.';
  if (h < 12) return 'Morning, you two.';
  if (h < 18) return 'Afternoon, you two.';
  return 'Evening, you two.';
};

const formatMemoryDate = (iso: string) => {
  const d = new Date(`${iso}T00:00:00`);
  if (Number.isNaN(d.getTime())) return iso;
  return `${MONTHS[d.getMonth()]} ${d.getDate()}, ${d.getFullYear()}`;
};

export default function HomeScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { user, partner, spaces, activeSpaceId } = useAppSelector((state) => state.auth);
  const { todayMood, partnerMood, insights: wellnessInsights } = useAppSelector((state) => state.wellness);
  const { highlights } = useAppSelector((state) => state.moments);
  const { goals } = useAppSelector((state) => state.planner);
  const { insights: aiInsights } = useAppSelector((state) => state.ai);

  // Heartbeat animation for the "Send a pulse" button
  const pulseAnim = useRef(new Animated.Value(1)).current;

  useEffect(() => {
    Animated.loop(
      Animated.sequence([
        Animated.timing(pulseAnim, { toValue: 1.18, duration: 210, useNativeDriver: true }),
        Animated.timing(pulseAnim, { toValue: 1, duration: 210, useNativeDriver: true }),
        Animated.timing(pulseAnim, { toValue: 1.12, duration: 210, useNativeDriver: true }),
        Animated.timing(pulseAnim, { toValue: 1, duration: 770, useNativeDriver: true }),
      ])
    ).start();
  }, [pulseAnim]);

  const partnerName = partner?.name ?? 'them';

  // Load dashboard data from the API whenever the tab is focused.
  const load = useCallback(() => {
    dispatch(fetchToday());
    dispatch(fetchScore());
    dispatch(fetchWellnessInsights());
    dispatch(fetchHighlights());
    dispatch(fetchGoals());
    dispatch(fetchAIInsights());
  }, [dispatch]);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load]),
  );

  const [refreshing, setRefreshing] = useState(false);
  const onRefresh = useCallback(() => {
    setRefreshing(true);
    load();
    setTimeout(() => setRefreshing(false), 800);
  }, [load]);

  const activeSpace = spaces.find((s) => s.id === activeSpaceId) ?? spaces[0] ?? null;
  const startDate =
    activeSpace?.anniversary_date || (activeSpace?.created_at ? activeSpace.created_at.slice(0, 10) : null);
  const daysTogether = startDate
    ? Math.max(0, Math.floor((Date.now() - new Date(`${startDate}T00:00:00`).getTime()) / 86400000) + 1)
    : null;
  const yearsTogether = startDate && daysTogether !== null ? Math.floor(daysTogether / 365) : 0;

  const latest = highlights?.recent?.[0] ?? null;
  const goal = goals?.find((g) => g.status === 'in_progress') ?? goals?.[0] ?? null;
  const aiMessage =
    aiInsights?.[0]?.content ??
    wellnessInsights?.[0]?.insight_description ??
    'Ask Emberlyn for date ideas, recaps, and more.';

  const sendPulse = () => {
    dispatch(showToast({ type: 'success', message: 'Pulse sent — they will feel it' }));
  };


  return (
    <SafeAreaView style={styles.container} edges={['top', 'left', 'right']}>
      <StatusBar barStyle="light-content" backgroundColor="#07100c" />

      <ScrollView
        style={styles.scrollView}
        contentContainerStyle={styles.scrollContent}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor="#34D399" colors={['#34D399']} />
        }
      >
        {/* Header Section */}
        <View style={styles.header}>
          <View>
            <Text style={styles.dateText}>{formatToday()}</Text>
            <Text style={styles.greetingText}>{greetingForHour()}</Text>
          </View>
          <View style={styles.avatarContainer}>
            <LinearGradient colors={['#34d399', '#059669']} style={styles.avatar1} />
            <LinearGradient colors={['#5eead4', '#0d9488']} style={styles.avatar2} />
          </View>
        </View>

        {/* Next Anniversary Card */}
        <LinearGradient
          colors={['rgba(16, 185, 129, 0.18)', 'rgba(13, 148, 136, 0.08)']}
          start={{ x: 0, y: 0 }}
          end={{ x: 1, y: 1 }}
          style={styles.anniversaryCard}
        >
          <Text style={styles.cardEyebrow}>Days together</Text>
          <View style={styles.anniversaryData}>
            <Text style={styles.anniversaryNumber}>{daysTogether ?? '—'}</Text>
            <Text style={styles.anniversarySub}>
              {startDate
                ? `days · ${yearsTogether} ${yearsTogether === 1 ? 'year' : 'years'} together`
                : 'Set your anniversary in Space settings'}
            </Text>
          </View>
          <View style={styles.anniversaryDecoCircle} />
        </LinearGradient>

        {/* 2-Column Grid Area */}
        <View style={styles.gridRow}>
          {/* Mood Card */}
          <View style={styles.halfCard}>
            <Text style={styles.cardEyebrow}>Today's mood</Text>
            <View style={styles.moodRow}>
              <View style={[styles.moodDot, { backgroundColor: todayMood?.color ?? 'rgba(255,255,255,0.15)' }]} />
              <Text style={styles.moodText}>You · {todayMood?.label ?? '—'}</Text>
            </View>
            <View style={styles.moodRow}>
              <View style={[styles.moodDot, { backgroundColor: partnerMood?.color ?? 'rgba(255,255,255,0.15)' }]} />
              <Text style={styles.moodText}>{partnerName} · {partnerMood?.label ?? '—'}</Text>
            </View>
          </View>

          {/* Pulse Button */}
          <TouchableOpacity style={styles.halfCard} activeOpacity={0.7} onPress={sendPulse}>
            <Text style={styles.cardEyebrow}>Thinking of {partnerName}?</Text>
            <View style={styles.pulseContent}>
              <View style={styles.pulseIconWrapper}>
                <Animated.View style={[styles.pulseHeart, { transform: [{ rotate: '45deg' }, { scale: pulseAnim }] }]} />
              </View>
              <Text style={styles.pulseText}>Send a pulse</Text>
            </View>
          </TouchableOpacity>
        </View>

        {/* Memory Card */}
        <TouchableOpacity style={styles.memoryCard} activeOpacity={0.9} onPress={() => navigation.navigate('Moments')}>
          <View style={styles.memoryPlaceholder}>
            <Text style={styles.memoryTag}>{latest ? '[ last memory ]' : '[ no memories yet ]'}</Text>
            {latest ? (
              <View style={styles.memoryPill}>
                <Text style={styles.memoryPillText}>{formatMemoryDate(latest.memory_date)}</Text>
              </View>
            ) : null}
          </View>
          <View style={styles.memoryFooter}>
            <Text style={styles.memoryTitle}>{latest?.title ?? 'Create your first memory'}</Text>
            <Text style={styles.memorySubtitle}>
              {latest
                ? `You added ${latest.media?.length ?? 0} ${latest.media?.length === 1 ? 'photo' : 'photos'}`
                : 'Capture a moment in Moments'}
            </Text>
          </View>
        </TouchableOpacity>

        {/* Emberlyn AI Card */}
        <LinearGradient
          colors={['rgba(94, 234, 212, 0.1)', 'rgba(16, 185, 129, 0.04)']}
          start={{ x: 0, y: 0 }}
          end={{ x: 1, y: 1 }}
          style={styles.aiCard}
        >
          <LinearGradient colors={['#34d399', '#0d9488']} style={styles.aiAvatar}>
            <Text style={styles.aiAvatarText}>A</Text>
          </LinearGradient>
          <View style={styles.aiContent}>
            <Text style={styles.cardEyebrow}>Emberlyn AI</Text>
            <Text style={styles.aiMessage}>{aiMessage}</Text>
            <Text style={styles.aiAction} onPress={() => navigation.navigate('AI')}>Ask Emberlyn →</Text>
          </View>
        </LinearGradient>

        {/* Shared Goal Card */}
        <Pressable style={styles.goalCard} onPress={() => navigation.navigate('Planner')}>
          <View style={styles.goalHeader}>
            <Text style={styles.goalTitle}>Shared goal · {goal?.title ?? 'No goal yet'}</Text>
            <Text style={styles.goalPercentage}>{goal ? `${goal.progress_percent}%` : '—'}</Text>
          </View>
          <View style={styles.goalTrack}>
            {goal ? (
              <LinearGradient
                colors={['#059669', '#34d399']}
                start={{ x: 0, y: 0 }}
                end={{ x: 1, y: 0 }}
                style={[styles.goalFill, { width: `${Math.min(100, Math.max(0, goal.progress_percent))}%` }]}
              />
            ) : null}
          </View>
        </Pressable>
      </ScrollView>
      <BottomNav active="Home" onNavigate={(tab) => navigation.navigate(tab)} />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#07100c',
  },
  scrollView: {
    flex: 1,
  },
  scrollContent: {
    padding: 20,
    paddingBottom: 40,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 22,
  },
  dateText: {
    color: 'rgba(200, 224, 214, 0.5)',
    fontSize: 13,
    marginBottom: 4,
  },
  greetingText: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 28,
    color: '#f2fbf7',
    lineHeight: 32,
  },
  avatarContainer: {
    flexDirection: 'row',
  },
  avatar1: {
    width: 38,
    height: 38,
    borderRadius: 19,
    borderWidth: 2,
    borderColor: '#0b1712',
    zIndex: 2,
  },
  avatar2: {
    width: 38,
    height: 38,
    borderRadius: 19,
    borderWidth: 2,
    borderColor: '#0b1712',
    marginLeft: -12,
    zIndex: 1,
  },
  cardEyebrow: {
    fontSize: 12,
    letterSpacing: 1.5,
    textTransform: 'uppercase',
    color: 'rgba(163, 214, 193, 0.7)',
    marginBottom: 12,
  },
  anniversaryCard: {
    borderRadius: 22,
    padding: 20,
    borderWidth: 1,
    borderColor: 'rgba(16, 185, 129, 0.22)',
    overflow: 'hidden',
    marginBottom: 12,
  },
  anniversaryData: {
    flexDirection: 'row',
    alignItems: 'baseline',
    marginTop: -4,
  },
  anniversaryNumber: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 46,
    color: '#f2fbf7',
    marginRight: 10,
  },
  anniversarySub: {
    color: 'rgba(200, 224, 214, 0.6)',
    fontSize: 14,
  },
  anniversaryDecoCircle: {
    position: 'absolute',
    right: -20,
    top: -20,
    width: 110,
    height: 110,
    borderRadius: 55,
    backgroundColor: 'rgba(52, 211, 153, 0.15)',
  },
  gridRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginBottom: 12,
  },
  halfCard: {
    width: '48%',
    borderRadius: 20,
    padding: 16,
    backgroundColor: 'rgba(255, 255, 255, 0.043)',
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.08)',
  },
  moodRow: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 9,
  },
  moodDot: {
    width: 10,
    height: 10,
    borderRadius: 5,
    marginRight: 9,
  },
  moodText: {
    color: '#e6f4ee',
    fontSize: 13.5,
    fontWeight: '600',
  },
  pulseContent: {
    flexDirection: 'row',
    alignItems: 'center',
    marginTop: 2,
  },
  pulseIconWrapper: {
    width: 26,
    height: 26,
    justifyContent: 'center',
    alignItems: 'center',
    marginRight: 10,
  },
  pulseHeart: {
    width: 14,
    height: 14,
    backgroundColor: '#34d399',
    borderTopLeftRadius: 7,
    borderTopRightRadius: 7,
    borderBottomLeftRadius: 7,
    borderBottomRightRadius: 0,
  },
  pulseText: {
    color: '#34d399',
    fontWeight: '700',
    fontSize: 14,
  },
  memoryCard: {
    borderRadius: 22,
    overflow: 'hidden',
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.08)',
    marginBottom: 12,
  },
  memoryPlaceholder: {
    height: 150,
    backgroundColor: 'rgba(52, 211, 153, 0.06)',
    flexDirection: 'row',
    alignItems: 'flex-end',
    justifyContent: 'space-between',
    padding: 14,
  },
  memoryTag: {
    fontFamily: 'monospace',
    fontSize: 10.5,
    color: 'rgba(200, 224, 214, 0.4)',
  },
  memoryPill: {
    backgroundColor: 'rgba(7, 16, 12, 0.7)',
    paddingVertical: 5,
    paddingHorizontal: 10,
    borderRadius: 20,
  },
  memoryPillText: {
    color: '#e6f4ee',
    fontSize: 11,
  },
  memoryFooter: {
    padding: 14,
    backgroundColor: 'rgba(255, 255, 255, 0.03)',
  },
  memoryTitle: {
    color: '#f2fbf7',
    fontWeight: '600',
    fontSize: 15,
  },
  memorySubtitle: {
    color: 'rgba(200, 224, 214, 0.5)',
    fontSize: 12.5,
    marginTop: 2,
  },
  aiCard: {
    borderRadius: 22,
    padding: 18,
    borderWidth: 1,
    borderColor: 'rgba(16, 185, 129, 0.18)',
    flexDirection: 'row',
    alignItems: 'flex-start',
    marginBottom: 12,
  },
  aiAvatar: {
    width: 34,
    height: 34,
    borderRadius: 11,
    alignItems: 'center',
    justifyContent: 'center',
    marginRight: 14,
  },
  aiAvatarText: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 18,
    color: '#04120c',
  },
  aiContent: {
    flex: 1,
  },
  aiMessage: {
    color: '#eaf6f0',
    fontSize: 14,
    lineHeight: 21,
    marginTop: -4,
  },
  aiAction: {
    color: '#34d399',
    fontWeight: '600',
    fontSize: 13,
    marginTop: 10,
  },
  goalCard: {
    borderRadius: 20,
    padding: 16,
    backgroundColor: 'rgba(255, 255, 255, 0.043)',
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.08)',
    marginBottom: 24,
  },
  goalHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 12,
  },
  goalTitle: {
    color: 'rgba(200, 224, 214, 0.5)',
    fontSize: 12,
  },
  goalPercentage: {
    color: '#34d399',
    fontSize: 12,
    fontWeight: '700',
  },
  goalTrack: {
    height: 8,
    borderRadius: 5,
    backgroundColor: 'rgba(255, 255, 255, 0.08)',
    overflow: 'hidden',
  },
  goalFill: {
    width: '68%',
    height: '100%',
    borderRadius: 5,
  },
});
