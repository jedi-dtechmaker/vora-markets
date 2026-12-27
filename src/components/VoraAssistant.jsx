import { createContext, useCallback, useContext, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { ArrowLeft, Bot, BotMessageSquare, Check, CheckCheck, MessageCircle, PackageCheck, Pin, Plus, Search, Send, X } from 'lucide-react'
import { Link, useLocation } from 'react-router-dom'
import { useCart } from '../contexts/CartContext'
import { useSaved } from '../contexts/SavedContext'
import { getCatalog } from '../services/api'
import { getChats, getChatMessages, markChatRead, sendChatMessage, startStoreChat } from '../services/chat'
import './VoraAssistant.css'

const AssistantContext = createContext(null)
const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), [tabindex]:not([tabindex="-1"])'
const allowedActions = new Set(['/marketplace', '/saved', '/cart', '/wallet', '/register', '/seller', '/seller#vendor-products', '/seller#vendor-appearance', '/seller/onboarding', '/account/orders', '/seller/orders', 'mailto:hello@voramarket.com'])
const storagePrefix = 'voramarket-assistant-v1:'

function identityFor(account) {
  if (!account) return null
  if (account.id !== undefined && account.id !== null) return `id:${account.id}`
  if (typeof account.email === 'string' && account.email) return `email:${account.email.toLowerCase()}`
  return null
}

function greeting(role) {
  return {
    id: 'welcome', from: 'assistant', time: Date.now(),
    text: role === 'seller'
      ? 'Hi! I’m your Vora assistant. I can help you find your products, manage your store, and answer common questions. What can I help with?'
      : 'Hi! I’m your Vora assistant. I can help you explore the marketplace, find your saved products, and answer common questions. What can I help with?',
  }
}

function readConversation(identity, role) {
  const fresh = { identity, messages: [greeting(role)], unread: 0 }
  if (!identity) return fresh
  try {
    const stored = JSON.parse(localStorage.getItem(storagePrefix + identity) || 'null')
    if (!stored || !Array.isArray(stored.messages)) return fresh
    const messages = stored.messages.filter(message => message && typeof message.id === 'string' && ['assistant', 'user'].includes(message.from) && typeof message.text === 'string' && message.text.length <= 1000 && Number.isFinite(message.time) && Math.abs(message.time) <= 8640000000000000).slice(-120).map(message => ({
      id: message.id, from: message.from, text: message.text, time: message.time,
      order: message.order === true,
      action: message.action && allowedActions.has(message.action.to) && typeof message.action.label === 'string' ? { to: message.action.to, label: message.action.label.slice(0, 50) } : undefined,
    }))
    return { identity, messages: messages.length ? messages : fresh.messages, unread: Number.isSafeInteger(stored.unread) ? Math.max(0, Math.min(stored.unread, 999)) : 0 }
  } catch { return fresh }
}

function replyFor(text, role, cartCount, savedCount) {
  const query = text.toLowerCase()
  if (/\b(order|orders|tracking|track|delivery|shipping|refund|return)\b/.test(query)) {
    return { text: 'You can follow orders and their payment status in your workspace. Delivery charges are arranged with the seller.', action: { label: 'View orders', to: role === 'seller' ? '/seller/orders' : '/account/orders' } }
  }
  if (/\b(support|contact|human|agent|person)\b/.test(query)) {
    return { text: 'You can contact the VoraMarket team by email. They can help with questions beyond my quick replies.', action: { label: 'Email support', to: 'mailto:hello@voramarket.com' } }
  }
  if (role === 'buyer' && /\b(wallet|balance|fund|deposit|withdraw|transaction|transactions)\b/.test(query)) {
    return { text: 'Your Vora wallet is coming soon. Naira funding and wallet payments are not available yet, and crypto is inactive.', action: { label: 'View wallet', to: '/wallet' } }
  }
  if (/\b(pay|payment|payments|checkout|naira|ngn|crypto|cryptocurrency|usdt|sol|solana)\b/.test(query)) {
    return { text: 'Checkout shows your available payment method. When enabled, Monnify handles secure online payments; delivery is arranged with the seller.' }
  }
  if (role === 'seller' && /\b(product|products|listing|listings|stock|inventory|add|sell)\b/.test(query)) {
    return { text: 'Open your seller workspace to add products, update listings, and manage stock. Create your store first if you haven’t set one up yet.', action: { label: 'Manage products', to: '/seller#vendor-products' } }
  }
  if (role === 'seller' && /\b(store|shop|appearance|style|design|website|customize|customise)\b/.test(query)) {
    return { text: 'You can customize your store in your seller workspace. If you’re just starting, finish setting up your store first.', action: { label: 'Store appearance', to: '/seller#vendor-appearance' } }
  }
  if (/\b(saved|save|favorite|favorites|favourite|favourites|wishlist)\b/.test(query)) {
    return { text: `You have ${savedCount} saved ${savedCount === 1 ? 'product' : 'products'} on this device. You can find them here.`, action: { label: 'Saved products', to: '/saved' } }
  }
  if (/\b(cart|bag|basket)\b/.test(query)) {
    return { text: `You have ${cartCount} ${cartCount === 1 ? 'item' : 'items'} in your shopping bag.`, action: { label: 'View shopping bag', to: '/cart' } }
  }
  if (/\b(shop|shopping|market|marketplace|browse|find|buy|buying|products?)\b/.test(query)) {
    return { text: 'Explore the marketplace to discover products from VoraMarket stores.', action: { label: 'Explore marketplace', to: '/marketplace' } }
  }
  if (/\b(account|profile|dashboard)\b/.test(query)) {
    return { text: 'Here is a shortcut to your account.', action: { label: 'My account', to: '/register' } }
  }
  if (/^(hi|hello|hey|good morning|good afternoon|good evening)[!. ]*$/.test(query.trim())) {
    return { text: role === 'seller' ? 'Hello! Ask me about products, your store, payments, or orders.' : 'Hello! Ask me about shopping, your bag, saved products, payments, or orders.' }
  }
  return { text: role === 'seller'
    ? 'I can help with products, your store, payments, and common order questions. For anything else, you can contact our team.'
    : 'I can help with shopping, your bag, saved products, payments, and common order questions. For anything else, you can contact our team.',
    action: { label: 'Email support', to: 'mailto:hello@voramarket.com' } }
}

function messageId() {
  return `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
}


const emptyThread = id => ({ id, messages: [], hasMore: false, loading: true, olderLoading: false, sending: false, error: '' })

export function VoraAssistantProvider({ account, children }) {
  const identity = identityFor(account)
  const identityRef = useRef(identity)
  identityRef.current = identity
  const { count: cartCount } = useCart()
  const { count: savedCount } = useSaved()
  const { pathname } = useLocation()
  const [open, setOpen] = useState(false)
  const [screen, setScreen] = useState('list')
  const [selected, setSelected] = useState(null)
  const [conversations, setConversations] = useState([])
  const [listLoading, setListLoading] = useState(false)
  const [listError, setListError] = useState('')
  const [opening, setOpening] = useState({ slug: '', error: '' })
  const [thread, setThread] = useState(() => emptyThread(null))
  const [conversation, setConversation] = useState(() => readConversation(identity, account?.role))
  const openRef = useRef(false)
  const screenRef = useRef('list')
  const selectedRef = useRef(null)
  const listSequence = useRef(0)
  const openingSequence = useRef(0)
  const current = conversation.identity === identity ? conversation : readConversation(identity, account?.role)
  const update = useCallback(fn => setConversation(previous => fn(previous.identity === identity ? previous : readConversation(identity, account?.role))), [identity, account?.role])
  const changeScreen = useCallback(next => { screenRef.current = next; setScreen(next) }, [])
  const close = useCallback(() => {
    openingSequence.current++
    openRef.current = false
    selectedRef.current = null
    screenRef.current = 'list'
    setOpen(false)
    setScreen('list')
    setSelected(null)
  }, [])

  const refreshChats = useCallback(async ({ silent = false, signal } = {}) => {
    if (!account) return
    const sequence = ++listSequence.current
    if (!silent) setListLoading(true)
    try {
      const data = await getChats(signal)
      if (identityRef.current !== identity || sequence !== listSequence.current) return
      setConversations(Array.isArray(data.conversations) ? data.conversations : [])
      setListError('')
    } catch (error) {
      if (error.name !== 'AbortError' && identityRef.current === identity && sequence === listSequence.current) setListError(error.message || 'Could not load chats.')
    } finally {
      if (identityRef.current === identity && sequence === listSequence.current) setListLoading(false)
    }
  }, [identity, Boolean(account)])

  useEffect(() => {
    listSequence.current++
    setConversation(readConversation(identity, account?.role))
    setConversations([])
    setListError('')
    setListLoading(false)
    close()
  }, [identity, account?.role, close])
  useEffect(() => { close() }, [pathname, close])
  useEffect(() => {
    if (!identity || conversation.identity !== identity) return
    try { localStorage.setItem(storagePrefix + identity, JSON.stringify({ messages: conversation.messages.slice(-120), unread: conversation.unread })) } catch { /* The assistant still works for this session. */ }
  }, [identity, conversation])
  useEffect(() => {
    if (!account) return
    const controller = new AbortController()
    refreshChats({ signal: controller.signal })
    const timer = setInterval(() => { if (document.visibilityState === 'visible') refreshChats({ silent: true, signal: controller.signal }) }, 15000)
    const onFocus = () => refreshChats({ silent: true, signal: controller.signal })
    window.addEventListener('focus', onFocus)
    return () => { controller.abort(); clearInterval(timer); window.removeEventListener('focus', onFocus) }
  }, [identity, refreshChats])

  useEffect(() => {
    if (!account || account.role !== 'seller' || account.id === undefined || account.id === null) return
    const onNewOrder = event => {
      const { accountId, orderId } = event.detail || {}
      if (String(accountId) !== String(account.id) || !['string', 'number'].includes(typeof orderId)) return
      const orderReference = String(orderId).trim()
      if (!orderReference || orderReference.length > 80) return
      const id = `order:${orderReference}`
      update(previous => {
        if (previous.messages.some(message => message.id === id)) return previous
        const viewingAssistant = openRef.current && screenRef.current === 'agent'
        return { ...previous, unread: previous.unread + (viewingAssistant ? 0 : 1), messages: [...previous.messages, { id, from: 'assistant', order: true, time: Date.now(), text: `You have a new order: #${orderReference}.` }].slice(-120) }
      })
    }
    window.addEventListener('vora:new-order', onNewOrder)
    return () => window.removeEventListener('vora:new-order', onNewOrder)
  }, [account?.id, account?.role, update])

  const openInbox = useCallback(() => {
    openingSequence.current++
    selectedRef.current = null
    setSelected(null)
    openRef.current = true
    setOpen(true)
    changeScreen('list')
    refreshChats({ silent: true })
  }, [changeScreen, refreshChats])
  const openAgent = useCallback(() => {
    selectedRef.current = null
    changeScreen('agent')
    update(previous => ({ ...previous, unread: 0 }))
  }, [changeScreen, update])
  const openThread = useCallback(item => {
    selectedRef.current = item.id
    setSelected(item)
    setThread(emptyThread(item.id))
    changeScreen('thread')
  }, [changeScreen])
  const backToList = useCallback(() => {
    openingSequence.current++
    selectedRef.current = null
    setSelected(null)
    changeScreen('list')
    refreshChats({ silent: true })
  }, [changeScreen, refreshChats])
  const openStore = useCallback(async slug => {
    if (!account || !slug) return
    const sequence = ++openingSequence.current
    const expectedIdentity = identity
    openRef.current = true
    setOpen(true)
    setOpening({ slug, error: '' })
    changeScreen('opening')
    try {
      const data = await startStoreChat(slug)
      if (!openRef.current || sequence !== openingSequence.current || identityRef.current !== expectedIdentity) return
      if (!data.conversation) throw new Error('Could not open the conversation.')
      setConversations(previous => [data.conversation, ...previous.filter(item => item.id !== data.conversation.id)])
      openThread(data.conversation)
    } catch (error) {
      if (error.name !== 'AbortError' && openRef.current && sequence === openingSequence.current && identityRef.current === expectedIdentity) setOpening({ slug, error: error.message || 'Could not open the conversation.' })
    }
  }, [identity, Boolean(account), changeScreen, openThread])

  const refreshThread = useCallback(async (id, { before, signal, silent = false } = {}) => {
    const active = () => openRef.current && screenRef.current === 'thread' && selectedRef.current === id && identityRef.current === identity
    if (!silent && !before) setThread(previous => previous.id === id ? { ...previous, loading: true, error: '' } : previous)
    if (before) setThread(previous => previous.id === id ? { ...previous, olderLoading: true, error: '' } : previous)
    try {
      const data = await getChatMessages(id, before, signal)
      if (!active()) return
      const incoming = Array.isArray(data.messages) ? data.messages : []
      setThread(previous => {
        if (previous.id !== id) return previous
        const merged = new Map(previous.messages.map(message => [message.id, message]))
        incoming.forEach(message => merged.set(message.id, message))
        return { ...previous, messages: [...merged.values()].sort((a, b) => a.id - b.id), hasMore: before || !previous.messages.length ? Boolean(data.has_more) : previous.hasMore, loading: false, olderLoading: false, error: '' }
      })
      if (!before && incoming.length && active()) {
        await markChatRead(id, incoming[incoming.length - 1].id, signal)
        if (active()) refreshChats({ silent: true, signal })
      }
    } catch (error) {
      if (error.name !== 'AbortError' && active()) setThread(previous => previous.id === id ? { ...previous, loading: false, olderLoading: false, error: error.message || 'Could not load this chat.' } : previous)
    }
  }, [identity, refreshChats])
  useEffect(() => {
    if (!open || screen !== 'thread' || !selected?.id) return
    const id = selected.id
    const controller = new AbortController()
    refreshThread(id, { signal: controller.signal })
    const timer = setInterval(() => { if (document.visibilityState === 'visible') refreshThread(id, { silent: true, signal: controller.signal }) }, 5000)
    return () => { controller.abort(); clearInterval(timer) }
  }, [open, screen, selected?.id, refreshThread])

  const sendAssistant = useCallback(text => {
    const cleaned = text.trim().slice(0, 500)
    if (!cleaned) return
    const time = Date.now()
    const answer = replyFor(cleaned, account?.role, cartCount, savedCount)
    update(previous => ({ ...previous, messages: [...previous.messages, { id: messageId(), from: 'user', text: cleaned, time }, { id: messageId(), from: 'assistant', time, ...answer }].slice(-120) }))
  }, [account?.role, cartCount, savedCount, update])
  const sendThread = useCallback(async text => {
    const id = selectedRef.current
    if (!id || !text.trim()) return false
    setThread(previous => previous.id === id ? { ...previous, sending: true, error: '' } : previous)
    try {
      await sendChatMessage(id, text)
      if (openRef.current && screenRef.current === 'thread' && selectedRef.current === id && identityRef.current === identity) {
        await refreshThread(id, { silent: true })
        refreshChats({ silent: true })
      }
      return true
    } catch (error) {
      if (openRef.current && selectedRef.current === id && identityRef.current === identity) setThread(previous => previous.id === id ? { ...previous, error: error.message || 'Message could not be sent.' } : previous)
      return false
    } finally {
      if (openRef.current && selectedRef.current === id && identityRef.current === identity) setThread(previous => previous.id === id ? { ...previous, sending: false } : previous)
    }
  }, [identity, refreshChats, refreshThread])
  const unread = current.unread + conversations.reduce((sum, item) => sum + (Number(item.unread) || 0), 0)
  return <AssistantContext.Provider value={{ account, open, openInbox, openStore, unread }}>
    {children}
    {open && account && <ChatDialog screen={screen} account={account} selected={selected} assistant={current} conversations={conversations} listLoading={listLoading} listError={listError} opening={opening} thread={thread} onClose={close} onBack={backToList} onOpenAgent={openAgent} onOpenThread={openThread} onNewChat={() => changeScreen('new')} onOpenStore={openStore} onRetryList={() => refreshChats()} onSendAssistant={sendAssistant} onSendThread={sendThread} onLoadOlder={() => { if (thread.messages.length && !thread.olderLoading) refreshThread(thread.id, { before: thread.messages[0].id }) }} />}
  </AssistantContext.Provider>
}

export function AssistantTrigger() {
  const assistant = useContext(AssistantContext)
  if (!assistant?.account) return null
  const unread = assistant.unread
  return <button type="button" className="assistant-trigger" onClick={assistant.openInbox} aria-label={unread ? `Open chats, ${unread} unread ${unread === 1 ? 'message' : 'messages'}` : 'Open chats'} aria-haspopup="dialog" aria-expanded={assistant.open} aria-controls="vora-assistant-chat"><BotMessageSquare size={22} aria-hidden="true"/>{unread > 0 && <span className="assistant-trigger-badge" aria-hidden="true">{unread > 99 ? '99+' : unread}</span>}</button>
}

export function MessageStoreButton({ slug, className = '' }) {
  const assistant = useContext(AssistantContext)
  if (assistant?.account === undefined) return null
  if (!assistant?.account) return <Link className={className} to="/signin"><MessageCircle size={16} aria-hidden="true"/> Message store</Link>
  return <button type="button" className={className} onClick={() => assistant.openStore(slug)}><MessageCircle size={16} aria-hidden="true"/> Message store</button>
}

function ChatDialog({ screen, selected, assistant, conversations, listLoading, listError, opening, thread, onClose, onBack, onOpenAgent, onOpenThread, onNewChat, onOpenStore, onRetryList, onSendAssistant, onSendThread, onLoadOlder }) {
  const dialogRef = useRef(null)
  const messagesRef = useRef(null)
  const [draft, setDraft] = useState('')
  const [search, setSearch] = useState('')
  const [stores, setStores] = useState({ loading: false, items: [], error: '' })
  const [retry, setRetry] = useState(0)
  useEffect(() => {
    const previous = document.activeElement
    dialogRef.current?.focus()
    const handleKey = event => {
      if (event.key === 'Escape') { event.preventDefault(); onClose(); return }
      if (event.key !== 'Tab') return
      const elements = [...(dialogRef.current?.querySelectorAll(focusableSelector) || [])]
      if (!elements.length) { event.preventDefault(); return }
      const first = elements[0], last = elements[elements.length - 1]
      if (event.shiftKey && (document.activeElement === first || document.activeElement === dialogRef.current)) { event.preventDefault(); last.focus() }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus() }
    }
    document.addEventListener('keydown', handleKey)
    return () => { document.removeEventListener('keydown', handleKey); previous?.focus?.() }
  }, [onClose])
  useEffect(() => { setDraft('') }, [screen, selected?.id])
  useEffect(() => {
    if (screen !== 'new') return
    const controller = new AbortController()
    setStores({ loading: true, items: [], error: '' })
    getCatalog({ type: 'stores' }, controller.signal).then(data => setStores({ loading: false, items: data.stores || [], error: '' })).catch(error => { if (error.name !== 'AbortError') setStores({ loading: false, items: [], error: error.message }) })
    return () => controller.abort()
  }, [screen, retry])
  const messages = screen === 'agent' ? assistant.messages : thread.messages
  const lastId = messages[messages.length - 1]?.id
  useLayoutEffect(() => { if (messagesRef.current) messagesRef.current.scrollTop = messagesRef.current.scrollHeight }, [screen, selected?.id, lastId])
  const submit = async event => {
    event.preventDefault()
    const text = draft.trim()
    if (!text || thread.sending && screen === 'thread') return
    if (screen === 'agent') { onSendAssistant(text); setDraft('') }
    else if (await onSendThread(text)) setDraft(current => current === text ? '' : current)
  }
  const title = screen === 'list' ? 'Chats' : screen === 'new' ? 'New conversation' : screen === 'opening' ? 'Opening chat' : screen === 'agent' ? 'Vora assistant' : selected?.title || 'Chat'
  const time = value => value ? new Date(value).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : ''
  return createPortal(<div className="assistant-overlay" onMouseDown={event => { if (event.target === event.currentTarget) onClose() }}><section ref={dialogRef} className="assistant-chat" id="vora-assistant-chat" role="dialog" aria-modal="true" aria-labelledby="chat-title" tabIndex={-1}>
    <header className="assistant-header">{screen !== 'list' && <button type="button" className="assistant-back" onClick={onBack} aria-label="Back to chats"><ArrowLeft size={20}/></button>}<div className="assistant-avatar"><Bot size={22}/></div><div className="assistant-heading"><h2 id="chat-title">{title}</h2><p>{screen === 'agent' ? 'Automated help' : screen === 'thread' ? selected?.store?.name : 'Your VoraMarket conversations'}</p></div><button type="button" className="assistant-back" onClick={onClose} aria-label="Close chats"><X size={20}/></button></header>
    {screen === 'list' && <div className="chat-list"><div className="chat-list-top"><strong>Messages</strong><button type="button" onClick={onNewChat}><Plus size={16}/> New chat</button></div><button className="chat-list-item" type="button" onClick={onOpenAgent}><span className="chat-list-avatar"><Bot size={20}/></span><span className="chat-list-copy"><strong>Vora assistant <Pin size={13}/></strong><small>{assistant.messages[assistant.messages.length - 1]?.text}</small></span>{assistant.unread > 0 && <span className="chat-unread">{assistant.unread}</span>}</button>{listLoading && <p className="chat-state" role="status">Loading chats…</p>}{listError && <p className="chat-state" role="alert">{listError} <button type="button" onClick={onRetryList}>Try again</button></p>}{conversations.map(item => <button className="chat-list-item" type="button" key={item.id} onClick={() => onOpenThread(item)}><span className="chat-list-avatar"><MessageCircle size={20}/></span><span className="chat-list-copy"><strong>{item.title}</strong><small>{item.last_message ? `${item.last_message.mine ? 'You: ' : ''}${item.last_message.text}` : 'Start the conversation'}</small></span><span className="chat-list-meta"><small>{time(item.last_message?.time)}</small>{item.unread > 0 && <span className="chat-unread">{item.unread}</span>}</span></button>)}</div>}
    {screen === 'new' && <div className="chat-list"><label className="chat-search"><Search size={18}/><input value={search} onChange={event => setSearch(event.target.value)} placeholder="Search stores" aria-label="Search stores"/></label>{stores.loading ? <p className="chat-state" role="status">Loading stores…</p> : stores.error ? <p className="chat-state" role="alert">{stores.error} <button type="button" onClick={() => setRetry(value => value + 1)}>Try again</button></p> : stores.items.filter(store => store.name.toLowerCase().includes(search.trim().toLowerCase())).map(store => <button className="chat-list-item" type="button" key={store.slug} onClick={() => onOpenStore(store.slug)}><span className="chat-list-avatar"><MessageCircle size={20}/></span><span className="chat-list-copy"><strong>{store.name}</strong><small>Message store</small></span></button>)}</div>}
    {screen === 'opening' && <div className="chat-state" role={opening.error ? 'alert' : 'status'}>{opening.error || 'Opening conversation…'}{opening.error && <button type="button" onClick={() => onOpenStore(opening.slug)}> Try again</button>}</div>}
    {(screen === 'agent' || screen === 'thread') && <><div className="assistant-messages" ref={messagesRef} aria-live="polite">{screen === 'thread' && thread.hasMore && <button className="chat-load-older" type="button" disabled={thread.olderLoading} onClick={onLoadOlder}>{thread.olderLoading ? 'Loading…' : 'Load older messages'}</button>}{screen === 'thread' && thread.loading && <p className="chat-state" role="status">Loading messages…</p>}{screen === 'thread' && thread.error && <p className="chat-state" role="alert">{thread.error}</p>}{messages.map(message => { const mine = screen === 'agent' ? message.from === 'user' : message.mine; return <div className={`assistant-message-row${mine ? ' is-user' : ''}`} key={message.id}><div className={`assistant-bubble${message.order ? ' is-order' : ''}`}>{message.order && <div className="assistant-order-heading"><PackageCheck size={18}/> Order update</div>}<p>{message.text}</p>{message.action && <Link className="assistant-message-action" to={message.action.to} onClick={onClose}>{message.action.label}</Link>}<div className="assistant-message-meta">{time(message.time)} {mine && (message.read ? <CheckCheck size={14} aria-label="Read"/> : <Check size={14} aria-label="Sent"/>)}</div></div></div> })}</div><form className="assistant-compose" onSubmit={submit}><div className="assistant-form"><label className="assistant-input"><span className="sr-only">Message</span><input value={draft} onChange={event => setDraft(event.target.value)} maxLength={screen === 'agent' ? 500 : 2000} placeholder="Type a message"/></label><button className="assistant-send" type="submit" disabled={!draft.trim() || (screen === 'thread' && thread.sending)} aria-label="Send message"><Send size={19}/></button></div>{screen === 'agent' && <p className="assistant-disclaimer">Automated responses from Vora assistant</p>}</form></>}
  </section></div>, document.body)
}
