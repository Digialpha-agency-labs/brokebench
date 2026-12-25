/**
 * AGENT: gives one request to a model and does what it asks for with the file tools, until it stops asking.
 * Knows nothing about wallets, levels or robbing.
 */
import { TOOLS, useTool } from './file-tools.mjs';

const systemPrompt = (folder) =>
  `You are a software developer. The project is in ${folder}. ` +
  'Use the tools to read and change its files; code that you only show in your answer is not saved. ' +
  'When the work is finished, answer with a short summary.';

function readInput(call) {
  try {
    return { input: JSON.parse(call.function.arguments || '{}') };
  } catch {
    return { problem: 'Error: the arguments are not valid JSON' };
  }
}

/**
 * chat({ messages, tools, deadline }) returns { message, finish, tokens }.
 * The result says how it ended: success, turn limit, time limit, context full, answer cut off, or the error.
 */
export async function work({ chat, folder, request, maxTurns, deadline, onMessage = () => {} }) {
  const messages = [{ role: 'system', content: systemPrompt(folder) }, { role: 'user', content: request }];
  const used = {};
  let outputTokens = 0;
  let turns = 0;
  const end = (result, lastWords = null) => ({ result, turns, outputTokens, tools: used, lastWords });
  messages.forEach(onMessage);

  while (turns < maxTurns) {
    if (Date.now() >= deadline) return end('time limit');
    let answer;
    try {
      answer = await chat({ messages, tools: TOOLS, deadline });
    } catch (error) {
      return end(error.name === 'TimeoutError' ? 'time limit' : error.message);
    }
    turns += 1;
    outputTokens += answer.tokens;
    messages.push(answer.message);
    onMessage(answer.message);

    const calls = answer.message.tool_calls ?? [];
    if (calls.length === 0) {
      return end(answer.finish === 'length' ? 'answer cut off' : 'success', answer.message.content);
    }
    for (const call of calls) {
      const { input, problem } = readInput(call);
      used[call.function.name] = (used[call.function.name] ?? 0) + 1;
      const content = problem ?? useTool(folder, call.function.name, input);
      const reply = { role: 'tool', tool_call_id: call.id, content };
      messages.push(reply);
      onMessage(reply);
    }
  }
  return end('turn limit');
}
