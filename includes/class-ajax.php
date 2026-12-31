<?php
namespace Shihela\YukdigitalzKnowledgeBase;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles all AJAX requests securely (Live Search, Voting, AI Chat).
 */
class Ajax {
	/**
	 * Hooks AJAX endpoints.
	 */
	public function init() {
		// AJAX Live Search
		add_action( 'wp_ajax_yukdigitalz_kb_search', array( $this, 'handle_search' ) );
		add_action( 'wp_ajax_nopriv_yukdigitalz_kb_search', array( $this, 'handle_search' ) );

		// AJAX Voting
		add_action( 'wp_ajax_yukdigitalz_kb_vote', array( $this, 'handle_vote' ) );
		add_action( 'wp_ajax_nopriv_yukdigitalz_kb_vote', array( $this, 'handle_vote' ) );

		// AJAX AI Chat
		add_action( 'wp_ajax_yukdigitalz_kb_ai_chat', array( $this, 'handle_ai_chat' ) );
		add_action( 'wp_ajax_nopriv_yukdigitalz_kb_ai_chat', array( $this, 'handle_ai_chat' ) );

		// Clear Search Logs Action (Admin Only)
		add_action( 'wp_ajax_yukdigitalz_kb_clear_search_logs', array( $this, 'handle_clear_search_logs' ) );
	}

	/**
	 * Performs secure, sanitized post searching.
	 */
	public function handle_search() {
		// Nonce check to verify source request
		check_ajax_referer( 'yukdigitalz_kb_ajax_nonce', 'security' );

		$query_str = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';

		if ( empty( $query_str ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Search term is empty', 'yukdigitalz-knowledge-base' ) ) );
		}

		$args = array(
			'post_type'      => 'yukdigitalz_kb_doc',
			'post_status'    => 'publish',
			'posts_per_page' => 10,
			'no_found_rows'  => true,
			's'              => $query_str,
		);
		$args = apply_filters( 'yukdigitalz_kb_search_query_args', $args, $query_str );

		$search_query = new \WP_Query( $args );
		$results = array();

		if ( $search_query->have_posts() ) {
			while ( $search_query->have_posts() ) {
				$search_query->the_post();
				$terms    = get_the_terms( get_the_ID(), 'yukdigitalz_kb_cat' );
				$cat_name = ( ! empty( $terms ) && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';

				$results[] = array(
					'id'        => get_the_ID(),
					'title'     => html_entity_decode( wp_strip_all_tags( get_the_title() ), ENT_QUOTES, 'UTF-8' ),
					'permalink' => esc_url_raw( get_permalink() ),
					'excerpt'   => html_entity_decode( wp_strip_all_tags( wp_trim_words( get_the_excerpt(), 15 ) ), ENT_QUOTES, 'UTF-8' ),
					'category'  => html_entity_decode( wp_strip_all_tags( $cat_name ), ENT_QUOTES, 'UTF-8' ),
				);
			}
			wp_reset_postdata();
		}

		// Expose filter for PRO addon to modify search results (e.g. inject vector search results)
		$results = apply_filters( 'yukdigitalz_kb_search_results', $results, $query_str );

		// Log search query analytics
		$this->log_search_query( $query_str, count( $results ) );

		if ( ! empty( $results ) ) {
			wp_send_json_success( $results );
		} else {
			wp_send_json_error( array( 'message' => esc_html__( 'No articles found matching this query.', 'yukdigitalz-knowledge-base' ) ) );
		}
	}

	/**
	 * Increments helpful or not-helpful feedback counters securely.
	 */
	public function handle_vote() {
		// Nonce check
		check_ajax_referer( 'yukdigitalz_kb_ajax_nonce', 'security' );

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$vote    = isset( $_POST['vote'] ) ? sanitize_key( wp_unslash( $_POST['vote'] ) ) : '';

		if ( ! $post_id || ! in_array( $vote, array( 'helpful', 'not_helpful' ), true ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid parameters', 'yukdigitalz-knowledge-base' ) ) );
		}

		// Ensure the target post is a published knowledge base article
		if ( get_post_type( $post_id ) !== 'yukdigitalz_kb_doc' || get_post_status( $post_id ) !== 'publish' ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid documentation article.', 'yukdigitalz-knowledge-base' ) ) );
		}

		// Check cookie to prevent multiple votes from same browser session
		$cookie_name = 'yukdigitalz_kb_voted_' . $post_id;
		if ( isset( $_COOKIE[ $cookie_name ] ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'You have already voted on this article.', 'yukdigitalz-knowledge-base' ) ) );
		}

		$meta_key = ( $vote === 'helpful' ) ? '_yukdigitalz_kb_helpful_votes' : '_yukdigitalz_kb_not_helpful_votes';
		$current_votes = (int) get_post_meta( $post_id, $meta_key, true );
		$new_votes = $current_votes + 1;
		update_post_meta( $post_id, $meta_key, $new_votes );

		// Set cookie for 30 days securely
		setcookie( $cookie_name, '1', time() + ( 30 * DAY_IN_SECONDS ), COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );

		wp_send_json_success( array(
			'message'     => esc_html__( 'Thank you for your feedback!', 'yukdigitalz-knowledge-base' ),
			'helpful'     => (int) get_post_meta( $post_id, '_yukdigitalz_kb_helpful_votes', true ),
			'not_helpful' => (int) get_post_meta( $post_id, '_yukdigitalz_kb_not_helpful_votes', true ),
		) );
	}

	/**
	 * Handles AJAX AI Chat request with RAG context retrieval and Gemini LLM.
	 */
	public function handle_ai_chat() {
		// Nonce check for security validation
		check_ajax_referer( 'yukdigitalz_kb_ajax_nonce', 'security' );

		$message = isset( $_POST['message'] ) ? sanitize_text_field( wp_unslash( $_POST['message'] ) ) : '';
		if ( function_exists( 'mb_substr' ) ) {
			$message = mb_substr( $message, 0, 500 );
		} else {
			$message = substr( $message, 0, 500 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- History JSON is decoded and each item is manually sanitized key-by-key below.
		$chat_history_raw = isset( $_POST['history'] ) ? json_decode( (string) wp_unslash( $_POST['history'] ), true ) : array();
		$chat_history     = array();
		if ( is_array( $chat_history_raw ) ) {
			// Cap conversation history to the last 10 turns to prevent token quota abuse.
			$chat_history_raw = array_slice( $chat_history_raw, -10 );
			foreach ( $chat_history_raw as $msg ) {
				if ( is_array( $msg ) ) {
					$role    = isset( $msg['role'] ) ? sanitize_key( $msg['role'] ) : 'user';
					$role    = in_array( $role, array( 'user', 'assistant', 'model' ), true ) ? $role : 'user';
					$content = isset( $msg['content'] ) ? sanitize_text_field( (string) $msg['content'] ) : '';
					if ( function_exists( 'mb_substr' ) ) {
						$content = mb_substr( $content, 0, 1000 );
					} else {
						$content = substr( $content, 0, 1000 );
					}
					if ( '' !== $content ) {
						$chat_history[] = array(
							'role'    => $role,
							'content' => $content,
						);
					}
				}
			}
		}

		if ( empty( $message ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Message is empty.', 'yukdigitalz-knowledge-base' ) ) );
		}

		// Security Rate-Limiting Check (One-way SHA-256 Hashed IP in Transients)
		$enable_rate_limit = (int) get_option( 'yukdigitalz_kb_enable_rate_limit', 1 );
		if ( $enable_rate_limit ) {
			$ip        = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$hashed_ip = substr( hash( 'sha256', $ip . wp_salt( 'nonce' ) ), 0, 32 );
			$limit_key = 'yukdigitalz_kb_rl_' . $hashed_ip;
			
			$max_queries = (int) get_option( 'yukdigitalz_kb_rate_limit_count', 20 );
			$limit_data = get_transient( $limit_key );

			if ( ! is_array( $limit_data ) ) {
				$limit_data = array(
					'count'   => 1,
					'expires' => time() + HOUR_IN_SECONDS,
				);
				set_transient( $limit_key, $limit_data, HOUR_IN_SECONDS );
			} else {
				$remaining = $limit_data['expires'] - time();
				if ( $remaining <= 0 ) {
					// Expired or resetting timer
					$limit_data = array(
						'count'   => 1,
						'expires' => time() + HOUR_IN_SECONDS,
					);
					set_transient( $limit_key, $limit_data, HOUR_IN_SECONDS );
				} else {
					$limit_data['count']++;
					if ( $limit_data['count'] > $max_queries ) {
						wp_send_json_error( array( 'message' => esc_html__( 'Chat quota reached. You have exceeded the maximum questions allowed per hour. Please try again later.', 'yukdigitalz-knowledge-base' ) ) );
					}
					set_transient( $limit_key, $limit_data, $remaining );
				}
			}
		}

		// RAG Step: Search documentation for relevant post records (retrieve top 3 results)
		$args = array(
			'post_type'      => 'yukdigitalz_kb_doc',
			'post_status'    => 'publish',
			'posts_per_page' => 3,
			'no_found_rows'  => true,
			's'              => $message,
		);
		$args = apply_filters( 'yukdigitalz_kb_ai_context_query_args', $args, $message );
		$search_query = new \WP_Query( $args );
		$context      = '';

		if ( $search_query->have_posts() ) {
			$context .= "Here are relevant documentation articles from our knowledge base:\n\n";
			while ( $search_query->have_posts() ) {
				$search_query->the_post();
				$context .= "Title: " . get_the_title() . "\n";
				$context .= "Content:\n" . wp_strip_all_tags( wp_trim_words( (string) get_the_content(), 250 ) ) . "\n\n";
			}
			wp_reset_postdata();
		}

		// Expose filter for PRO addon to modify/augment chat context (e.g. inject vector search context)
		$context = apply_filters( 'yukdigitalz_kb_ai_chat_context', $context, $message, $chat_history );

		// Compile the System prompt instructions
		$bot_name      = __( 'Yukdigitalz KB AI Assistant', 'yukdigitalz-knowledge-base' );
		$site_name     = get_bloginfo( 'name' );
		$system_prompt = "You are a friendly and professional AI assistant named '{$bot_name}' for '{$site_name}'.\n";
		$system_prompt .= "Your primary task is to answer visitor questions using the documentation/knowledge base provided below.\n";
		$system_prompt .= "Strict Guidelines:\n";
		$system_prompt .= "1. Answer visitor questions ONLY based on the documentation provided below. Do not make assumptions outside this context.\n";
		$system_prompt .= "2. If the answer is not present in the documentation, honestly state that you do not know or cannot find it in our documentation.\n";
		$system_prompt .= "3. Answer using the same language used by the visitor.\n";
		$system_prompt .= "4. Keep your answers concise, structured, and clear. Use bullet points or lists where appropriate.\n\n";

		if ( ! empty( $context ) ) {
			$system_prompt .= "Documentation Context:\n{$context}\n";
		}

		$ai_response = '';

		// Scenario A: Native WordPress AI Client support (WP 7.0+ / custom helper)
		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			$wp_history = array();
			if ( is_array( $chat_history ) ) {
				foreach ( $chat_history as $msg ) {
					$role    = isset( $msg['role'] ) ? $msg['role'] : 'user';
					$content = isset( $msg['content'] ) ? $msg['content'] : '';

					if ( 'user' === $role ) {
						if ( class_exists( 'WordPress\AiClient\Messages\DTO\UserMessage' ) && class_exists( 'WordPress\AiClient\Messages\DTO\MessagePart' ) ) {
							$wp_history[] = new \WordPress\AiClient\Messages\DTO\UserMessage( array( new \WordPress\AiClient\Messages\DTO\MessagePart( $content ) ) );
						}
					} elseif ( 'assistant' === $role || 'model' === $role ) {
						if ( class_exists( 'WordPress\AiClient\Messages\DTO\ModelMessage' ) && class_exists( 'WordPress\AiClient\Messages\DTO\MessagePart' ) ) {
							$wp_history[] = new \WordPress\AiClient\Messages\DTO\ModelMessage( array( new \WordPress\AiClient\Messages\DTO\MessagePart( $content ) ) );
						}
					}
				}
			}

			try {
				$builder = call_user_func( 'wp_ai_client_prompt', $message )
					->using_system_instruction( $system_prompt )
					->using_temperature( 0.7 );

				if ( ! empty( $wp_history ) ) {
					$builder->with_history( ...$wp_history );
				}

				if ( $builder->is_supported_for_text_generation() ) {
					$result = $builder->generate_text();
					if ( ! is_wp_error( $result ) && is_string( $result ) ) {
						$ai_response = $result;
					}
				}
			} catch ( \Throwable $e ) {
				// Suppress client instantiation or type crashes and allow fallback execution
			}
		}

		// Fallback: Allow Pro plugin or extensions to handle AI response if WP AI Client is empty
		if ( empty( $ai_response ) ) {
			$ai_response = apply_filters( 'yukdigitalz_kb_ai_fallback_response', '', $message, $system_prompt, $chat_history );
		}

		if ( empty( $ai_response ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'WordPress AI Client is not configured. Please activate and configure the WordPress AI Client plugin to enable AI features.', 'yukdigitalz-knowledge-base' ) ) );
		}

		wp_send_json_success( array( 'response' => $ai_response ) );
	}

	/**
	 * Logs search queries and their results count in a database option.
	 *
	 * @param string $term Query string.
	 * @param int    $results_count Results count.
	 */
	private function log_search_query( $term, $results_count ) {
		$term = sanitize_text_field( $term );
		$term = trim( $term );
		if ( empty( $term ) ) {
			return;
		}
		
		// Convert to lowercase safely (multibyte)
		if ( function_exists( 'mb_strtolower' ) ) {
			$term = mb_strtolower( $term );
		} else {
			$term = strtolower( $term );
		}

		$logs = get_option( 'yukdigitalz_kb_search_logs', array() );
		if ( ! is_array( $logs ) ) {
			$logs = array();
		}

		if ( isset( $logs[ $term ] ) ) {
			$logs[ $term ]['hits']++;
			$logs[ $term ]['results_count'] = $results_count;
			$logs[ $term ]['last_searched'] = time();
		} else {
			$logs[ $term ] = array(
				'hits'          => 1,
				'results_count' => $results_count,
				'last_searched' => time(),
			);
		}

		// Sort by hits DESC, then by last_searched DESC
		uasort( $logs, function( $a, $b ) {
			if ( $a['hits'] === $b['hits'] ) {
				return $b['last_searched'] - $a['last_searched'];
			}
			return $b['hits'] - $a['hits'];
		} );

		// Cap size to 100 entries to prevent option database bloat
		if ( count( $logs ) > 100 ) {
			$logs = array_slice( $logs, 0, 100, true );
		}

		update_option( 'yukdigitalz_kb_search_logs', $logs, false );
	}

	/**
	 * Deletes all search analytics logs.
	 */
	public function handle_clear_search_logs() {
		check_ajax_referer( 'yukdigitalz_kb_ajax_nonce', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Unauthorized access', 'yukdigitalz-knowledge-base' ) ) );
		}

		delete_option( 'yukdigitalz_kb_search_logs' );
		wp_send_json_success( array( 'message' => esc_html__( 'Search logs cleared successfully.', 'yukdigitalz-knowledge-base' ) ) );
	}
}
