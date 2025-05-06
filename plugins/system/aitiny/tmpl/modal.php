<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

?>
<div id="plg_system_aitiny_modal" style="display: none">
	<div>
		<h4>
			<span>TinyAI – Conversation</span>
			<button type="button" id="plg_system_aitiny_close">
				<span aria-hidden="true">X</span>
				<span class="visually-hidden">Close</span>
			</button>
		</h4>

		<details id="plg_system_aitiny_card_prompt" class="plg_system_aitiny_card" open>
			<summary>
				Conversation
			</summary>
			<div>
				<label for="plg_system_aitiny_prompt">
					Prompt
				</label>
				<textarea id="plg_system_aitiny_prompt" cols="30" rows="10"></textarea>
				<small>This is what you ask the AI to do.</small>
				<div>
					<button type="button"
							id="plg_system_aitiny_send"
					>
						<span class="fa fa-fw fa-paper-plane" aria-hidden="true"></span>
						Send
					</button>
				</div>
			</div>
		</details>

		<details id="plg_system_aitiny_card_content" class="plg_system_aitiny_card">
			<summary>
				Content
			</summary>
			<div id="plg_system_aitiny_content">
				<p>Some sample content goes here</p>
			</div>
			<small>This is the content the AI will work with (you reference it as “the following text” in your prompt).</small>
		</details>

		<details id="plg_system_aitiny_response_card" class="plg_system_aitiny_card" open>
			<summary>
				AI Response
			</summary>
			<div>
				<button type="button"
						id="plg_system_aitiny_stop"
				>
					<span class="fa fa-fw fa-xmark" aria-hidden="true"></span>
					Stop
				</button>
				<button type="button"
						id="plg_system_aitiny_accept"
				>
					<span class="fa fa-fw fa-check" aria-hidden="true"></span>
					Accept
				</button>
			</div>
			<div id="plg_system_aitiny_response">
				<p>This is the response I got from the AI server. Beep boop.</p>
			</div>
		</details>
	</div>
</div>
