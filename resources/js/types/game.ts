export type GamePhase =
    | 'LOBBY'
    | 'QUESTION_INTRO'
    | 'QUESTION_ACTIVE'
    | 'CLUE_ACTIVE'
    | 'EVALUATING'
    | 'QUESTION_RESULTS'
    | 'LEADERBOARD'
    | 'PODIUM'
    | 'FINISHED';

export type GameRole = 'player' | 'stage' | 'host' | 'single';

export type OptionColor = 'red' | 'blue' | 'yellow' | 'green';

export interface GameMedia {
    type: 'image' | 'audio' | 'video' | 'youtube';
    url: string;
    start_sec: number | null;
    end_sec: number | null;
}

export interface StageOption {
    id: number;
    label: string;
    text: string;
    color: OptionColor;
}

export interface StageClue {
    index: number;
    text: string | null;
    media: GameMedia | null;
}

export interface QuestionResultsBlock {
    correct_option_ids: number[];
    accepted_answers: string[];
    distribution: Array<{
        id: number;
        label: string;
        text: string;
        count: number;
        is_correct: boolean;
    }>;
    correct_count: number;
    incorrect_count: number;
}

export interface LeaderboardEntry {
    rank: number;
    player_id: number;
    nickname: string;
    score: number;
    streak: number;
    delta: number;
}

export interface EvaluationGroup {
    normalized_text: string;
    display_samples: string[];
    answer_ids: number[];
    count: number;
    status: 'pending' | 'approved' | 'rejected';
    evaluated_by: 'auto' | 'host' | null;
}

export interface EvaluationBlock {
    visible: boolean;
    pending_count: number;
    groups: EvaluationGroup[];
}

export interface HostPlayerRow {
    id: number;
    nickname: string;
    score: number;
    streak: number;
    connected: boolean;
    has_answered: boolean;
    is_banned: boolean;
}

export interface StageSnapshot {
    version: number;
    phase_version?: number;
    server_now: string;
    pin: string;
    quiz_title?: string;
    quiz_cover_url?: string | null;
    phase: GamePhase;
    phase_started_at: string | null;
    duration_ms: number | null;
    screen_mode: 'single' | 'dual';
    players_count: number;
    answered_count: number;
    lobby: {
        join_url: string;
        players: Array<{ id: number; nickname: string }>;
    };
    question: {
        index: number;
        total: number;
        type: 'choice' | 'text' | 'clues';
        prompt: string;
        media: GameMedia | null;
        options: StageOption[] | null;
        clues: StageClue[] | null;
        current_clue?: StageClue | null;
        current_clue_index?: number;
        total_clues: number;
    } | null;
    solution?: {
        answer_text?: string | null;
        accepted_answers: string[];
        answer_image_url: string | null;
    } | null;
    results: QuestionResultsBlock | null;
    leaderboard: LeaderboardEntry[] | null;
}

export interface HostSnapshot {
    session_id?: number;
    version: number;
    phase_version?: number;
    server_now: string;
    pin: string;
    quiz_title?: string;
    quiz_cover_url?: string | null;
    phase: GamePhase;
    phase_started_at: string | null;
    duration_ms: number | null;
    screen_mode: 'single' | 'dual';
    offline_mode: boolean;
    question: {
        id: number;
        index: number;
        total: number;
        type: 'choice' | 'text' | 'clues';
        clues_mode: 'locked' | 'editable' | null;
        current_clue_index: number;
        total_clues: number;
        prompt: string;
        accepted_answers: string[];
    } | null;
    players: HostPlayerRow[];
    evaluation: EvaluationBlock;
    allowed_actions: string[];
}

export interface SingleSnapshot extends StageSnapshot {
    session_id?: number;
    offline_mode: boolean;
    players: HostPlayerRow[];
    evaluation: EvaluationBlock;
    allowed_actions: string[];
    host_question_meta: HostSnapshot['question'];
}

export interface PlayerSnapshot {
    version: number;
    server_now: string;
    pin: string;
    quiz_title?: string;
    quiz_cover_url?: string | null;
    phase: GamePhase;
    phase_started_at: string | null;
    duration_ms: number | null;
    me: {
        player_id: number;
        nickname: string;
        score: number;
        streak: number;
        rank: number;
        is_banned: boolean;
        has_answered: boolean;
        can_edit_answer: boolean;
        last_submitted_text: string | null;
        last_selected_option_ids: number[] | null;
        last_question_outcome: {
            is_correct: boolean;
            points_base: number;
            points_streak: number;
            points_total: number;
        } | null;
    };
    question: {
        index: number;
        total: number;
        type: 'choice' | 'text' | 'clues';
        prompt: string | null;
        clue_index: number | null;
        total_clues: number | null;
        choice_config: {
            options: Array<{ id: number; label: string; color: OptionColor }>;
            requires_submit: boolean;
        } | null;
    } | null;
}
