import { useEffect } from 'react';
import { useAppDispatch } from '../store/hooks';
import { syncChat } from '../store/slices/chatSlice';

/**
 * Lightweight polling loop. Starts when the component mounts and is cleaned
 * up on unmount. The polling cursor (last_event_id) lives in the chat slice,
 * so no messages are ever missed between calls.
 */
export function useChatPolling(intervalMs = 3000) {
  const dispatch = useAppDispatch();

  useEffect(() => {
    const id = setInterval(() => {
      dispatch(syncChat());
    }, intervalMs);
    return () => clearInterval(id);
  }, [dispatch, intervalMs]);
}
