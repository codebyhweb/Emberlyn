import React from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { CompositeScreenProps } from '@react-navigation/native';
import type { BottomTabScreenProps } from '@react-navigation/bottom-tabs';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import BottomNav from '../components/BottomNav';
import { MainTabParamList, RootStackParamList } from '../navigation/types';
import { logout } from '../store/slices/authSlice';
import { useAppDispatch, useAppSelector } from '../store/hooks';

type Props = CompositeScreenProps<
  BottomTabScreenProps<MainTabParamList, 'Space'>,
  NativeStackScreenProps<RootStackParamList>
>;

interface Module {
  title: string;
  sub: string;
  glyph: string;
  icon: [string, string];
  bg: [string, string] | null;
  onPress?: () => void;
}

export default function SpaceScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { user } = useAppSelector((state) => state.auth);

  const firstName = user?.name.split(' ')[0] ?? '';

  const MODULES: Module[] = [
    {
      title: 'Plan', sub: 'Events, trips, tasks', glyph: 'P',
      icon: ['#34d399', '#0d9488'], bg: ['rgba(16,185,129,0.14)', 'rgba(255,255,255,0.03)'],
      onPress: () => navigation.navigate('Planner'),
    },
    {
      title: 'Emberlyn AI', sub: 'Your companion', glyph: 'A',
      icon: ['#5eead4', '#10b981'], bg: ['rgba(94,234,212,0.12)', 'rgba(255,255,255,0.03)'],
      onPress: () => navigation.navigate('AI'),
    },
    {
      title: 'Vault', sub: 'Locked & private', glyph: 'V',
      icon: ['#34d399', '#059669'], bg: null,
      onPress: () => navigation.navigate('Vault'),
    },
    {
      title: 'Together', sub: 'Location & safety', glyph: 'T',
      icon: ['#5eead4', '#0d9488'], bg: null,
    },
    {
      title: 'Life', sub: 'Shared finances', glyph: 'L',
      icon: ['#34d399', '#10b981'], bg: null,
      onPress: () => navigation.navigate('Finance'),
    },
    {
      title: 'Play', sub: 'Games & challenges', glyph: 'G',
      icon: ['#a3e635', '#34d399'], bg: ['rgba(16,185,129,0.1)', 'rgba(255,255,255,0.03)'],
      onPress: () => navigation.navigate('Feel'),
    },
  ];

  return (
    <View style={styles.shell}>
      <Screen>
        <ScrollView contentContainerStyle={styles.content} showsVerticalScrollIndicator={false}>
        <Text style={styles.heading}>Space</Text>
        <Text style={styles.subtitle}>Everything else for {firstName} & your partner.</Text>

        <Pressable
          onPress={() => navigation.navigate('SpaceSettings')}
          style={({ pressed }) => [styles.settingsRow, pressed && styles.cardPressed]}
        >
          <LinearGradient colors={['#34d399', '#0d9488']} style={styles.settingsRowDot}>
            <MaterialCommunityIcons name="cog-outline" size={18} color="#04120c" />
          </LinearGradient>
          <View style={styles.settingsRowBody}>
            <Text style={styles.settingsRowTitle}>Space settings</Text>
            <Text style={styles.settingsRowSub}>Name & anniversary date</Text>
          </View>
          <Text style={styles.settingsRowChevron}>›</Text>
        </Pressable>

        <View style={styles.grid}>
          {MODULES.map((m) => (
            <Pressable
              key={m.title}
              onPress={m.onPress}
              disabled={!m.onPress}
              style={({ pressed }) => [styles.cardWrap, pressed && styles.cardPressed]}
            >
              <LinearGradient
                colors={m.bg ?? ['rgba(255,255,255,0.045)', 'rgba(255,255,255,0.045)']}
                start={{ x: 0.1, y: 0.1 }}
                end={{ x: 1, y: 1 }}
                style={styles.card}
              >
                <LinearGradient
                  colors={m.icon}
                  start={{ x: 0.2, y: 0.1 }}
                  end={{ x: 0.9, y: 1 }}
                  style={styles.icon}
                >
                  <Text style={styles.iconGlyph}>{m.glyph}</Text>
                </LinearGradient>
                <Text style={styles.cardTitle}>{m.title}</Text>
                <Text style={styles.cardSub}>{m.sub}</Text>
              </LinearGradient>
            </Pressable>
          ))}
        </View>

        <Pressable onPress={() => dispatch(logout())} style={({ pressed }) => [styles.signOut, pressed && styles.cardPressed]}>
          <Text style={styles.signOutText}>Sign out</Text>
        </Pressable>
        </ScrollView>
      </Screen>
      <BottomNav active="Space" onNavigate={(tab) => navigation.navigate(tab)} />
    </View>
  );
}

const styles = StyleSheet.create({
  shell: {
    flex: 1,
    backgroundColor: '#07100c',
  },
  content: {
    paddingTop: 12,
    paddingBottom: 40,
  },
  heading: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 30,
    color: '#F2FBF7',
    letterSpacing: -0.5,
    marginBottom: 6,
  },
  subtitle: {
    color: 'rgba(200,224,214,0.55)',
    fontSize: 14.5,
    lineHeight: 22,
    marginBottom: 24,
  },
  settingsRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
    padding: 14,
    borderRadius: 18,
    backgroundColor: 'rgba(255,255,255,0.04)',
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.08)',
    marginBottom: 20,
  },
  settingsRowDot: {
    width: 42,
    height: 42,
    borderRadius: 21,
    alignItems: 'center',
    justifyContent: 'center',
  },
  settingsRowBody: {
    flex: 1,
  },
  settingsRowTitle: {
    color: '#F2FBF7',
    fontSize: 15,
    fontWeight: '700',
  },
  settingsRowSub: {
    color: 'rgba(200,224,214,0.55)',
    fontSize: 12.5,
    marginTop: 2,
  },
  settingsRowChevron: {
    color: 'rgba(200,224,214,0.45)',
    fontSize: 22,
    marginTop: -2,
  },
  grid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
  },
  cardWrap: {
    flexBasis: '47%',
    flexGrow: 1,
    borderRadius: 20,
    overflow: 'hidden',
  },
  card: {
    borderRadius: 20,
    borderWidth: 1,
    borderColor: 'rgba(255,255,255,0.06)',
    padding: 18,
    gap: 10,
  },
  cardPressed: {
    opacity: 0.85,
  },
  icon: {
    width: 44,
    height: 44,
    borderRadius: 22,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 4,
  },
  iconGlyph: {
    color: '#04120C',
    fontSize: 18,
    fontWeight: '800',
  },
  cardTitle: {
    color: '#F2FBF7',
    fontSize: 16,
    fontWeight: '700',
  },
  cardSub: {
    color: 'rgba(200,224,214,0.55)',
    fontSize: 12.5,
    lineHeight: 17,
  },
  signOut: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 32,
    paddingVertical: 14,
    borderRadius: 16,
    backgroundColor: 'rgba(248,113,113,0.06)',
    borderWidth: 1,
    borderColor: 'rgba(248,113,113,0.2)',
  },
  signOutText: {
    color: '#F87171',
    fontSize: 14,
    fontWeight: '600',
  },
});
