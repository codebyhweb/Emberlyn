import React, { useEffect } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchAIAnalytics } from '../store/slices/aiSlice';
import { colors, radius, spacing, typography } from '../theme';
import { AI_ASSISTANTS, AI_INSIGHT_ICONS } from '../types/ai';

type Props = NativeStackScreenProps<RootStackParamList, 'AI'>;

export default function AIHomeScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { analytics, insights, recommendations, loading } = useAppSelector((s) => s.ai);

  useEffect(() => {
    dispatch(fetchAIAnalytics());
  }, [dispatch]);

  return (
    <Screen scroll>
      <Text style={styles.title}>Emberlyn AI</Text>
      <Text style={styles.subtitle}>Your intelligence layer, built around you two.</Text>

      {/* Quick assistant actions */}
      <Text style={styles.sectionTitle}>Ask an assistant</Text>
      <View style={styles.assistantGrid}>
        {AI_ASSISTANTS.map((assistant) => (
          <Pressable
            key={assistant.key}
            style={({ pressed }) => [styles.assistantCard, pressed && styles.pressed]}
            onPress={() => navigation.navigate('AIChatThread', { assistant: assistant.key })}
          >
            <Text style={styles.assistantIcon}>{assistant.icon}</Text>
            <Text style={styles.assistantTitle}>{assistant.title}</Text>
            <Text style={styles.assistantTagline}>{assistant.tagline}</Text>
          </Pressable>
        ))}
      </View>

      {/* Suggestions */}
      {recommendations.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Suggested for you</Text>
          {recommendations.slice(0, 3).map((rec, i) => (
            <Pressable
              key={i}
              style={styles.recCard}
              onPress={() => navigation.navigate('AIChatThread', { assistant: 'general' })}
            >
              <Text style={styles.recIcon}>{rec.icon}</Text>
              <View style={styles.recBody}>
                <Text style={styles.recTitle}>{rec.title}</Text>
                <Text style={styles.recDesc}>{rec.description}</Text>
              </View>
            </Pressable>
          ))}
        </>
      ) : null}

      {/* Relationship insights preview */}
      {insights.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Relationship intelligence</Text>
          {insights.slice(0, 3).map((insight) => (
            <View key={insight.id} style={styles.insightRow}>
              <Text style={styles.insightIcon}>{AI_INSIGHT_ICONS[insight.insight_type] ?? '💡'}</Text>
              <Text style={styles.insightText}>{insight.content}</Text>
            </View>
          ))}
        </>
      ) : loading ? (
        <Text style={styles.empty}>Gathering your relationship signals…</Text>
      ) : null}

      {/* Quick nav */}
      <Text style={styles.sectionTitle}>Explore</Text>
      <View style={styles.navRow}>
        <Pressable style={styles.navCard} onPress={() => navigation.navigate('AIChat')}>
          <Text style={styles.navIcon}>💬</Text>
          <Text style={styles.navTitle}>Conversations</Text>
        </Pressable>
        <Pressable style={styles.navCard} onPress={() => navigation.navigate('AIInsights')}>
          <Text style={styles.navIcon}>📊</Text>
          <Text style={styles.navTitle}>Insights</Text>
        </Pressable>
        <Pressable style={styles.navCard} onPress={() => navigation.navigate('AIMemoryCenter')}>
          <Text style={styles.navIcon}>🧠</Text>
          <Text style={styles.navTitle}>Memory Center</Text>
        </Pressable>
      </View>

      {analytics ? (
        <View style={styles.footer}>
          <Text style={styles.footerText}>
            💚 Level {analytics.couple.level} · {analytics.couple.xp} XP · {analytics.couple.ai_interactions} AI chats
          </Text>
          {analytics.ai_enabled ? (
            <Text style={styles.footerModel}>Model: {analytics.routing?.provider ?? 'deepseek'}</Text>
          ) : (
            <Text style={styles.footerWarn}>AI is currently disabled — add a DeepSeek API key to enable chat.</Text>
          )}
        </View>
      ) : null}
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
    marginBottom: spacing.sm,
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  assistantGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
  },
  assistantCard: {
    width: '48%',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  pressed: {
    backgroundColor: colors.surfaceAlt,
  },
  assistantIcon: {
    fontSize: 24,
  },
  assistantTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '700',
    marginTop: spacing.xs,
  },
  assistantTagline: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  recCard: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
  },
  recIcon: {
    fontSize: 20,
    marginRight: spacing.md,
  },
  recBody: {
    flex: 1,
  },
  recTitle: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  recDesc: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: 2,
  },
  insightRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.md,
    padding: spacing.md,
    marginBottom: spacing.sm,
  },
  insightIcon: {
    fontSize: 18,
    marginRight: spacing.sm,
    marginTop: 2,
  },
  insightText: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.body,
    lineHeight: 22,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  navRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
  },
  navCard: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.md,
    marginHorizontal: 4,
    alignItems: 'center',
  },
  navIcon: {
    fontSize: 22,
  },
  navTitle: {
    color: colors.textPrimary,
    fontSize: typography.caption,
    fontWeight: '600',
    marginTop: spacing.xs,
  },
  footer: {
    marginTop: spacing.lg,
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.md,
    padding: spacing.md,
  },
  footerText: {
    color: colors.textPrimary,
    fontSize: typography.caption,
  },
  footerModel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.xs,
  },
  footerWarn: {
    color: colors.warning,
    fontSize: typography.caption,
    marginTop: spacing.xs,
  },
});
