import React from 'react';
import { Pressable, ScrollView, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { MaterialCommunityIcons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { RootStackParamList } from '../navigation/types';
import { selectSpace } from '../store/slices/authSlice';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { Space } from '../types';

type Props = NativeStackScreenProps<RootStackParamList, 'Spaces'>;

/**
 * Space picker — shown when a user has 0 or many spaces.
 * Tap a space to open it (auto-switches the active space).
 */
export default function SpacesScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { user, spaces, activeSpaceId } = useAppSelector((state) => state.auth);
  const memoryCount = useAppSelector((state) => state.moments.moments.length);

  const membersMeta = (space: Space) => {
    if (!space.pair_id) {
      return 'waiting for partner';
    }
    const partner = space.partner_name ?? 'your partner';
    if (memoryCount > 0) {
      return `You & ${partner} · ${memoryCount} ${memoryCount === 1 ? 'memory' : 'memories'}`;
    }
    return `You & ${partner}`;
  };

  const open = (space: Space) => {
    dispatch(selectSpace(space.id));
    if (space.pair_id) {
      navigation.replace('MainTabs');
    } else {
      navigation.replace('Pairing');
    }
  };

  return (
    <LinearGradient colors={['#0B1712', '#08110D', '#070F0B']} locations={[0, 0.6, 1]} style={styles.container}>
      <ScrollView contentContainerStyle={styles.content} showsVerticalScrollIndicator={false}>
        <View style={styles.header}>
          {navigation.canGoBack() ? (
            <TouchableOpacity style={styles.backButton} onPress={() => navigation.goBack()} activeOpacity={0.8}>
              <Text style={styles.backButtonText}>‹</Text>
            </TouchableOpacity>
          ) : null}
        </View>

        <Text style={styles.title}>Choose a space</Text>
        <Text style={styles.subtitle}>
          {spaces.length === 0
            ? 'Create a space for you two, or join with a code.'
            : 'Pick a space to open. You can be part of several.'}
        </Text>

        {spaces.map((space) => {
          const active = space.id === activeSpaceId;
          return (
            <Pressable
              key={space.id}
              onPress={() => open(space)}
              style={({ pressed }) => [styles.card, pressed && styles.cardPressed]}
            >
              <LinearGradient colors={['#34d399', '#0d9488']} style={styles.avatar}>
                <Text style={styles.avatarText}>{space.name.charAt(0).toUpperCase()}</Text>
              </LinearGradient>
              <View style={styles.cardBody}>
                <Text style={styles.cardName}>{space.name}</Text>
                <Text style={styles.cardMeta}>{membersMeta(space)}</Text>
              </View>
              {active ? (
                <MaterialCommunityIcons name="check-circle" size={22} color="#34D399" />
              ) : (
                <MaterialCommunityIcons name="chevron-right" size={22} color="rgba(200,224,214,0.35)" />
              )}
            </Pressable>
          );
        })}

        <View style={styles.actions}>
          <Pressable
            onPress={() => navigation.navigate('CreateSpace')}
            style={({ pressed }) => [styles.primaryBtn, pressed && styles.pressed]}
          >
            <LinearGradient colors={['#10B981', '#059669']} style={styles.primaryGradient}>
              <MaterialCommunityIcons name="plus" size={18} color="#04120C" />
              <Text style={styles.primaryText}>Create a space</Text>
            </LinearGradient>
          </Pressable>
          <Pressable
            onPress={() => navigation.navigate('EnterCode')}
            style={({ pressed }) => [styles.outlineBtn, pressed && styles.pressed]}
          >
            <MaterialCommunityIcons name="link-variant" size={18} color="#34D399" />
            <Text style={styles.outlineText}>Join with a code</Text>
          </Pressable>
        </View>

        <Text style={styles.accountLine}>Signed in as {user?.email}</Text>
      </ScrollView>
    </LinearGradient>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
  },
  content: {
    flexGrow: 1,
    paddingHorizontal: 34,
    paddingTop: 60,
    paddingBottom: 40,
  },
  header: {
    marginBottom: 20,
  },
  backButton: {
    width: 44,
    height: 44,
    borderRadius: 22,
    backgroundColor: 'rgba(255, 255, 255, 0.04)',
    borderWidth: 1,
    borderColor: 'rgba(16, 185, 129, 0.15)',
    justifyContent: 'center',
    alignItems: 'center',
  },
  backButtonText: {
    color: '#DCEFE7',
    fontSize: 28,
    lineHeight: 32,
    marginLeft: -2,
    marginTop: -4,
  },
  title: {
    fontFamily: 'InstrumentSerif_400Regular',
    fontSize: 34,
    lineHeight: 38,
    color: '#F2FBF7',
    letterSpacing: -0.5,
    marginBottom: 14,
  },
  subtitle: {
    color: 'rgba(200, 224, 214, 0.55)',
    fontSize: 14.5,
    lineHeight: 23,
    marginBottom: 28,
  },
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: 'rgba(255, 255, 255, 0.04)',
    borderRadius: 20,
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.08)',
    padding: 16,
    marginBottom: 12,
    gap: 14,
  },
  cardPressed: {
    opacity: 0.85,
    borderColor: 'rgba(52, 211, 153, 0.5)',
  },
  avatar: {
    width: 46,
    height: 46,
    borderRadius: 23,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarText: {
    color: '#04120C',
    fontSize: 20,
    fontWeight: '800',
  },
  cardBody: {
    flex: 1,
  },
  cardName: {
    color: '#F2FBF7',
    fontSize: 16,
    fontWeight: '700',
  },
  cardMeta: {
    color: 'rgba(200, 224, 214, 0.55)',
    fontSize: 13,
    marginTop: 2,
  },
  actions: {
    flexDirection: 'row',
    gap: 12,
    marginTop: 20,
  },
  primaryBtn: {
    flex: 1,
    borderRadius: 18,
    overflow: 'hidden',
  },
  primaryGradient: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingVertical: 16,
  },
  primaryText: {
    color: '#04120C',
    fontSize: 14,
    fontWeight: '700',
  },
  outlineBtn: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    backgroundColor: 'rgba(255, 255, 255, 0.04)',
    borderWidth: 1,
    borderColor: 'rgba(52, 211, 153, 0.3)',
    borderRadius: 18,
    paddingVertical: 16,
  },
  outlineText: {
    color: '#34D399',
    fontSize: 14,
    fontWeight: '700',
  },
  pressed: {
    opacity: 0.85,
  },
  accountLine: {
    color: 'rgba(200, 224, 214, 0.4)',
    fontSize: 12,
    textAlign: 'center',
    marginTop: 26,
  },
});
