export interface ApiErrorBody { status?: string; message?: string; code?: string; errors?: Record<string, string[]>; }

export class LocalApiError extends Error implements ApiErrorBody {
  constructor(message: string, public status = 400, public code?: string, public errors?: Record<string, string[]>) {
    super(message);
    this.name = 'LocalApiError';
  }
}

export const apiClient = {
  get: async <T = any>(url: string, config?: any): Promise<{ data: T }> => ({ data: await localRequest<T>({ method: 'GET', url, ...config }) }),
  post: async <T = any>(url: string, data?: unknown, config?: any): Promise<{ data: T }> => ({ data: await localRequest<T>({ method: 'POST', url, data, ...config }) }),
  put: async <T = any>(url: string, data?: unknown, config?: any): Promise<{ data: T }> => ({ data: await localRequest<T>({ method: 'PUT', url, data, ...config }) }),
  patch: async <T = any>(url: string, data?: unknown, config?: any): Promise<{ data: T }> => ({ data: await localRequest<T>({ method: 'PATCH', url, data, ...config }) }),
  delete: async <T = any>(url: string, config?: any): Promise<{ data: T }> => ({ data: await localRequest<T>({ method: 'DELETE', url, ...config }) }),
};

export async function request<T>(config: any): Promise<T> { return localRequest<T>(config); }

async function localRequest<T>(config: any): Promise<T> {
  const url = String(config?.url ?? '');
  const method = String(config?.method ?? 'GET').toUpperCase();
  const raw = config?.data;
  const body = typeof raw === 'string' ? safeParse(raw) : raw;
  const { loadLocalData, saveLocalData, nextId, now } = await import('./localData');
  const store = await loadLocalData();
  const d: any = store.data;
  const id = Number(url.split('/').filter(Boolean).pop());
  const ok = (value: unknown) => ({ status: 'success', data: value } as T);

  if (url.startsWith('/auth')) {
    if (url.endsWith('/register') || url.endsWith('/login')) {
      store.token = 'local-session';
      if (body?.name || body?.email) store.user = { ...store.user, name: body?.name ?? store.user.name, email: body?.email ?? store.user.email };
      await saveLocalData();
      return ok({ token: 'local-session', token_type: 'Bearer', expires_in: 31536000, user: store.user, spaces: store.spaces });
    }
    if (url.endsWith('/me')) return ok({ user: store.user, spaces: store.spaces });
    if (url.endsWith('/create-space')) {
      const space = { id: nextId(store.spaces), uuid: `space-${Date.now()}`, name: body?.space_name ?? 'New Space', code: `S${Date.now().toString().slice(-6)}`, pair_id: 1, created_by: store.user.id, created_at: now(), anniversary_date: null, partner_id: null, partner_name: null, partner_email: null };
      store.spaces.push(space); await saveLocalData();
      return ok({ space, space_code: space.code, spaces: store.spaces });
    }
    if (url.endsWith('/join-space')) return ok({ space: store.spaces[0], spaces: store.spaces });
    if (url.endsWith('/logout')) { store.token = null; await saveLocalData(); return ok(null); }
    return ok({ user: store.user, spaces: store.spaces });
  }

  if (url.startsWith('/vault')) {
    const folderId = body?.folder_id ?? id;
    const items = d.vaultItems.filter((item: any) => !folderId || item.folder_id === folderId);
    if (url.includes('/list')) return ok({ folders: d.vaultFolders, items, stats: { total_items: d.vaultItems.length, locked_items: d.vaultItems.filter((x: any) => x.is_locked).length } });
    if (url.includes('/folders')) return ok({ folders: d.vaultFolders });
    if (url.includes('/folder/create')) { const folder = { id: nextId(d.vaultFolders), uuid: `folder-${Date.now()}`, pair_id: 1, name: body?.name ?? 'Folder', description: body?.description ?? null, is_locked: !!body?.is_locked, item_count: 0, created_by: store.user.id, created_at: now(), updated_at: now() }; d.vaultFolders.push(folder); await saveLocalData(); return ok({ folder }); }
    if (url.includes('/folder/update')) { const folder = d.vaultFolders.find((f: any) => f.id === (body?.id ?? id)); if (folder) Object.assign(folder, body, { updated_at: now() }); await saveLocalData(); return ok({ folder }); }
    if (url.includes('/folder/delete')) { d.vaultFolders = d.vaultFolders.filter((f: any) => f.id !== body?.id); await saveLocalData(); return ok(null); }
    if (url.includes('/upload')) { const item = { id: nextId(d.vaultItems), uuid: `vault-${Date.now()}`, pair_id: 1, user_id: store.user.id, user_name: store.user.name, folder_id: body?.folder_id ?? null, folder_name: null, title: body?.title ?? 'Vault item', description: body?.description ?? null, file_type: 'document', encrypted_file_path: 'local', thumbnail_path: null, file_size: 0, mime_type: 'application/octet-stream', is_locked: !!body?.is_locked, has_thumbnail: false, created_at: now(), updated_at: now() }; d.vaultItems.push(item); await saveLocalData(); return ok({ item }); }
    if (url.includes('/logs')) return ok({ logs: d.vaultLogs });
    if (url.includes('/item/update')) { const item = d.vaultItems.find((x: any) => x.id === id); if (item) Object.assign(item, body, { updated_at: now() }); await saveLocalData(); return ok({ item }); }
    if (url.includes('/item/')) { const item = d.vaultItems.find((x: any) => x.id === id); if (method === 'DELETE') { d.vaultItems = d.vaultItems.filter((x: any) => x.id !== id); await saveLocalData(); return ok(null); } return ok({ item: item ?? null }); }
    if (url.includes('/pin/set')) { d.vaultPin = body?.pin; await saveLocalData(); return ok({ has_pin: true }); }
    if (url.includes('/pin/status')) return ok({ has_pin: !!d.vaultPin });
    if (url.includes('/unlock')) return ok({ token: 'local-vault-token', expires_in: 3600 });
    if (url.includes('/lock')) return ok(null);
    return ok({});
  }

  if (url.startsWith('/planner') || url.includes('/tasks') || url.includes('/events') || url.includes('/goals') || url.includes('/habits')) {
    if (url.includes('/dashboard')) return ok({ tasks: d.tasks, events: d.events, goals: d.goals, habits: d.habits, bucket: d.bucket });
    if (url.includes('/task')) {
      if (method === 'DELETE') { d.tasks = d.tasks.filter((x: any) => x.id !== id); await saveLocalData(); return ok(null); }
      const task = { ...body, id: id || nextId(d.tasks), uuid: `task-${Date.now()}`, title: body?.title ?? 'Task', status: 'pending', created_at: now() };
      if (id) { const i = d.tasks.findIndex((x: any) => x.id === id); if (i >= 0) d.tasks[i] = { ...d.tasks[i], ...task }; } else d.tasks.push(task);
      await saveLocalData(); return ok({ task, completed: body?.completed ?? false, xp_awarded: 10 });
    }
    if (url.includes('/event')) {
      if (method === 'DELETE') { d.events = d.events.filter((x: any) => x.id !== id); await saveLocalData(); return ok(null); }
      const event = { ...body, id: id || nextId(d.events), title: body?.title ?? 'Event', start_at: body?.start_at ?? now(), end_at: body?.end_at ?? now() };
      if (id) { const i = d.events.findIndex((x: any) => x.id === id); if (i >= 0) d.events[i] = { ...d.events[i], ...event }; } else d.events.push(event);
      await saveLocalData(); return ok({ event });
    }
    if (url.includes('/goal')) {
      const goal = { ...body, id: id || nextId(d.goals), title: body?.title ?? 'Goal', current_value: body?.current_value ?? 0, target_value: body?.target_value ?? 100, status: 'active' };
      if (id) { const i = d.goals.findIndex((x: any) => x.id === id); if (i >= 0) d.goals[i] = { ...d.goals[i], ...goal }; } else d.goals.push(goal);
      await saveLocalData(); return ok({ goal, newly_achieved: false });
    }
    if (url.includes('/bucket')) {
      const item = { ...body, id: id || nextId(d.bucket), title: body?.title ?? 'Bucket item', completed: !!body?.completed };
      if (id) { const i = d.bucket.findIndex((x: any) => x.id === id); if (i >= 0) d.bucket[i] = { ...d.bucket[i], ...item }; } else d.bucket.push(item);
      await saveLocalData(); return ok({ item });
    }
    if (url.includes('/habit')) {
      const habit = { ...body, id: id || nextId(d.habits), name: body?.name ?? 'Habit', completed: !!body?.completed };
      if (id) { const i = d.habits.findIndex((x: any) => x.id === id); if (i >= 0) d.habits[i] = { ...d.habits[i], ...habit }; } else d.habits.push(habit);
      await saveLocalData(); return ok({ habit, completed: !!body?.completed });
    }
    return ok({ tasks: d.tasks, events: d.events, goals: d.goals, items: d.bucket, habits: d.habits });
  }

  if (url.startsWith('/notifications') || url.includes('/engagement') || url.includes('/scheduler')) {
    if (url.includes('/unread-count')) return ok({ unread_count: d.notifications.filter((n: any) => !n.is_read).length });
    if (url.includes('/preferences')) {
      if (method === 'PUT') { d.preferences = { ...d.preferences, ...(body?.category ? { [body.category]: { ...(d.preferences[body.category] ?? {}), [body.channel]: !!body.enabled } } : body) }; await saveLocalData(); }
      return ok({ preferences: d.preferences, categories: ['system', 'care'], channels: ['push', 'email'] });
    }
    if (url.includes('/summary')) return ok({ unread_count: d.notifications.length, streak_days: 1, engagement_score: 60 });
    if (url.includes('/nudges')) return ok({ nudges: [] });
    if (url.includes('/streaks')) return ok({ streaks: [] });
    if (url.includes('/reminders')) {
      if (method === 'POST') { const reminder = { ...body, id: nextId(d.reminders), created_at: now() }; d.reminders.push(reminder); await saveLocalData(); return ok({ reminder }); }
      return ok({ reminders: d.reminders });
    }
    if (url.startsWith('/notifications/list')) return ok({ notifications: d.notifications, unread_count: d.notifications.filter((n: any) => !n.is_read).length, categories: ['system', 'care'] });
    if (url.includes('/device/register')) return ok(null);
    if (url.includes('/mark-read')) { d.notifications.forEach((n: any) => { if (!body?.id || n.id === body.id) n.is_read = true; }); await saveLocalData(); return ok(null); }
    if (url.includes('/delete')) return ok(null);
    return ok({ logs: d.logs });
  }

  if (url.startsWith('/finance') || url.includes('/analytics')) {
    if (url.includes('/analytics') || url.includes('/finance/analytics')) return ok({ total_income: 0, total_expenses: 0, net_savings: 0, budget_usage: 0, by_category: [], daily: [], monthly: [], insights: [], labels: [], values: [], totals: {} });
    if (url.includes('/reports')) return ok({ report: { period: body?.type ?? 'weekly', total_expenses: 0, total_income: 0, by_category: [], generated_at: now() } });
    if (url.includes('/expenses')) {
      if (method === 'DELETE') { d.expenses = d.expenses.filter((x: any) => x.id !== id); await saveLocalData(); return ok(null); }
      const expense = { ...body, id: id || nextId(d.expenses), amount: Number(body?.amount ?? 0), title: body?.title ?? 'Expense', category: body?.category ?? 'Other', date: body?.date ?? now() };
      if (id) { const i = d.expenses.findIndex((x: any) => x.id === id); if (i >= 0) d.expenses[i] = { ...d.expenses[i], ...expense }; } else d.expenses.push(expense);
      await saveLocalData(); return ok({ expense });
    }
    if (url.includes('/budgets')) {
      const budget = { ...body, id: id || nextId(d.budgets), category: body?.category ?? 'Other', limit: Number(body?.limit ?? body?.amount ?? 0), spent: 0, status: body?.status ?? 'active' };
      if (id) { const i = d.budgets.findIndex((x: any) => x.id === id); if (i >= 0) d.budgets[i] = { ...d.budgets[i], ...budget }; } else d.budgets.push(budget);
      await saveLocalData(); return ok({ budget, budgets: d.budgets });
    }
    if (url.includes('/savings')) {
      if (url.includes('/contribute')) { const found = d.savings.find((x: any) => x.id === body?.id); if (found) found.saved_amount = Number(found.saved_amount) + Number(body?.amount ?? 0); await saveLocalData(); return ok({ goal: found ?? null, newly_achieved: false }); }
      const goal = { ...body, id: id || nextId(d.savings), name: body?.name ?? 'Savings goal', target_amount: Number(body?.target_amount ?? body?.target ?? 0), saved_amount: Number(body?.saved_amount ?? 0), status: body?.status ?? 'active' };
      if (id) { const i = d.savings.findIndex((x: any) => x.id === id); if (i >= 0) d.savings[i] = { ...d.savings[i], ...goal }; } else d.savings.push(goal);
      await saveLocalData(); return ok({ goal, goals: d.savings });
    }
    if (url.includes('/bills')) {
      if (url.includes('/pay')) { const found = d.bills.find((x: any) => x.id === id); if (found) found.status = 'paid'; await saveLocalData(); return ok({ bill: found ?? null }); }
      const bill = { ...body, id: id || nextId(d.bills), name: body?.name ?? 'Bill', amount: Number(body?.amount ?? 0), status: body?.status ?? 'unpaid', due_date: body?.due_date ?? now() };
      if (id) { const i = d.bills.findIndex((x: any) => x.id === id); if (i >= 0) d.bills[i] = { ...d.bills[i], ...bill }; } else d.bills.push(bill);
      await saveLocalData(); return ok({ bill, bills: d.bills });
    }
    return ok({ expenses: d.expenses, budgets: d.budgets, goals: d.savings, bills: d.bills });
  }

  if (url.startsWith('/moments') || url.includes('/collection')) {
    if (url.includes('/collections')) {
      const collection = { ...body, id: id || nextId(d.collections), uuid: `collection-${Date.now()}`, title: body?.title ?? 'Collection', description: body?.description ?? null, moment_count: 0, created_at: now() };
      if (url.includes('/collection/list')) return ok({ collections: d.collections });
      if (url.includes('/collection/details')) return ok({ collection: d.collections.find((c: any) => c.id === id) ?? collection, moments: d.moments });
      if (method === 'DELETE') d.collections = d.collections.filter((c: any) => c.id !== id); else if (!url.includes('/add') && !url.includes('/remove')) d.collections.push(collection);
      await saveLocalData(); return ok({ collection, collections: d.collections });
    }
    if (url.includes('/highlights')) return ok({ moments: d.moments, highlights: d.moments.slice(0, 3) });
    if (url.includes('/comments')) {
      if (method === 'DELETE') return ok(null);
      const comment = { id: nextId(d.momentComments), uuid: `comment-${Date.now()}`, moment_id: id, user_id: store.user.id, user_name: store.user.name, content: body?.comment ?? body?.content ?? '', created_at: now() };
      d.momentComments.push(comment); await saveLocalData(); return ok({ comment, comments: d.momentComments });
    }
    if (url.includes('/details')) { const moment = d.moments.find((m: any) => m.id === id) ?? d.moments[0]; return ok({ moment: moment ?? null, media: moment?.media ?? [], comments: d.momentComments }); }
    if (url.includes('/upload')) return ok({ media: { id: Date.now(), moment_id: body?.moment_id ?? id, url: 'local://media', type: 'image', sort_order: body?.sort_order ?? 0 } });
    if (url.includes('/react') || url.includes('/unreact')) return ok({ reaction_count: 1, my_reaction: url.includes('/unreact') ? null : body?.reaction_type ?? 'heart' });
    if (method === 'DELETE') { d.moments = d.moments.filter((m: any) => m.id !== id); await saveLocalData(); return ok(null); }
    const moment = { ...body, id: id || nextId(d.moments), uuid: `moment-${Date.now()}`, content: body?.content ?? body?.caption ?? '', visibility: body?.visibility ?? 'space', media: [], created_at: now(), updated_at: now() };
    if (id) { const i = d.moments.findIndex((m: any) => m.id === id); if (i >= 0) d.moments[i] = { ...d.moments[i], ...moment }; } else d.moments.push(moment);
    await saveLocalData(); return ok({ moment, moments: d.moments, has_more: false, next_cursor: null });
  }

  if (url.startsWith('/chat')) {
    if (url.includes('/messages')) {
      if (method === 'POST') { const message = { id: nextId(d.chatMessages), uuid: `msg-${Date.now()}`, sender_id: store.user.id, sender_name: store.user.name, message: body?.message ?? body?.content ?? '', content: body?.message ?? body?.content ?? '', media_url: null, message_type: 'text', created_at: now(), read_at: null, delivered_at: now() }; d.chatMessages.push(message); await saveLocalData(); return ok({ message, duplicate: false, messages: d.chatMessages }); }
      return ok({ messages: d.chatMessages, has_more: false, next_cursor: null });
    }
    if (url.includes('/sync')) return ok({ messages: d.chatMessages, events: [], last_event_id: d.chatMessages.length });
    if (url.includes('/upload')) return ok({ url: 'local://media', mime: 'application/octet-stream', type: 'file', media_type: 'file', name: body?.name ?? 'file', size: 0 });
    return ok({ updated: d.chatMessages.length, message: null, messages: d.chatMessages });
  }

  if (url.startsWith('/ai')) {
    if (url.includes('/chat')) { const conversationId = Number(body?.conversation_id ?? nextId(d.conversations)); const conversation = d.conversations.find((c: any) => c.id === conversationId) ?? { id: conversationId, uuid: `conv-${conversationId}`, title: String(body?.message ?? 'New chat').slice(0, 40), created_at: now(), updated_at: now() }; d.conversations = [...d.conversations.filter((c: any) => c.id !== conversationId), conversation]; await saveLocalData(); return ok({ reply: 'This is a local demo reply. Your conversation is stored on this device.', model_used: 'local', conversation_id: conversationId, conversation }); }
    if (url.includes('/conversations')) return ok({ conversations: d.conversations });
    if (url.includes('/conversation/')) return ok({ conversation: d.conversations.find((c: any) => c.id === id) ?? { id, uuid: `conv-${id}`, title: 'Local chat', created_at: now(), updated_at: now() }, messages: [] });
    if (url.includes('/insights')) return ok({ insights: d.insights });
    if (url.includes('/recommendations')) return ok({ recommendations: [] });
    if (url.includes('/memory')) { if (url.includes('/save')) { const memory = { id: nextId(d.memories), uuid: `memory-${Date.now()}`, memory_type: body?.memory_type ?? 'general', content: body?.content ?? '', created_at: now() }; d.memories.push(memory); await saveLocalData(); return ok({ memory }); } return ok({ memories: d.memories, types: ['general', 'preference'] }); }
    return ok({ total_requests: 0, total_tokens: 0, estimated_cost: 0, usage_by_day: [], models: [], routing: {} });
  }

  if (url.startsWith('/wellness')) {
    if (url.includes('/today')) return ok({ mood: d.moods[0] ?? null, checkin: d.checkins[0] ?? null });
    if (url.includes('/mood-history')) return ok({ entries: d.moods, moods: d.moods });
    if (url.includes('/checkin-history')) return ok({ checkins: d.checkins });
    if (url.includes('/score-history')) return ok({ scores: d.scores });
    if (url.includes('/score')) return ok({ score: 70, factors: {}, scores: d.scores });
    if (url.includes('/insights')) return ok({ insights: d.insights });
    const mood = { id: nextId(d.moods), mood: body?.mood ?? 'calm', note: body?.note ?? '', created_at: now(), user_id: store.user.id };
    d.moods.unshift(mood); await saveLocalData(); return ok({ mood, checkin: mood, checkins: d.checkins, entries: d.moods, moods: d.moods });
  }

  if (url.startsWith('/plans') || url.startsWith('/subscription') || url.startsWith('/payments') || url.startsWith('/referral')) {
    if (url.startsWith('/plans')) return ok({ plans: [{ code: 'free', name: 'Free', price_monthly: 0, price_yearly: 0, features: [] }, { code: 'plus', name: 'Plus', price_monthly: 9.99, price_yearly: 99, features: ['AI insights'] }] });
    if (url === '/subscription') return ok({ plan_code: 'free', plan_name: 'Free', status: 'active', current_period_end: null, features: {} });
    if (url.includes('/features')) return ok({ features: {} });
    if (url.includes('/subscribe')) return ok({ plan_code: body?.plan_code ?? 'plus', plan_name: 'Plus', status: 'active', current_period_end: null, features: {} });
    if (url.includes('/cancel')) return ok({ cancelled: true });
    if (url.includes('/history')) return ok({ payments: [] });
    if (url.includes('/checkout')) return ok({ checkout_url: 'local://checkout', reference: `local-${Date.now()}` });
    if (url.includes('/code')) return ok({ code: 'LOCALREF', reward_days: 7 });
    if (url.includes('/apply')) return ok({ referral: { code: body?.code, status: 'applied' } });
    return ok({ code: 'LOCALREF', referrals_count: 0, rewards: 0, usage: { total_requests: 0, total_tokens: 0, estimated_cost: 0, usage_by_day: [] }, overview: { plan_code: 'free', usage: {}, limits: {} }, status: 'active' });
  }

  if (url.startsWith('/space')) {
    if (url.includes('/settings')) { const space = store.spaces[0]; if (body) Object.assign(space, body); await saveLocalData(); return ok({ space }); }
    return ok({ space: store.spaces[0] });
  }
  return ok({});
}

function safeParse(value: string): any { try { return JSON.parse(value); } catch { return value; } }

export function getErrorMessage(error: unknown): string {
  if (error instanceof Error && error.message) return error.message;
  return 'Something went wrong. Please try again.';
}
