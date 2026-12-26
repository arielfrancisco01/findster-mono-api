<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerificationQuestionRequest;
use App\Http\Resources\AdminQuestionResource;
use App\Models\DocumentType;
use App\Models\DocumentTypeQuestion;
use App\Support\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Perguntas de verificação de cada tipo (só o Administrador). Quem pede a recuperação de um achado tem de responder
 * às perguntas activas do tipo. Os pedidos já feitos guardam o texto que lhes foi mostrado, por isso editar ou
 * apagar uma pergunta não altera pedidos antigos.
 */
class VerificationQuestionController extends Controller
{
    public function index(DocumentType $documentType): JsonResponse
    {
        $questions = $documentType->questions()->orderBy('sort_order')->orderBy('id')->get();

        return ApiResponse::success('Perguntas obtidas com sucesso.', [
            'questions' => AdminQuestionResource::collection($questions)->resolve(),
        ]);
    }

    public function store(VerificationQuestionRequest $request, DocumentType $documentType): JsonResponse
    {
        $question = $documentType->questions()->create([
            'question' => trim($request->validated('question')),
            'sort_order' => $request->validated('sort_order') ?? ((int) $documentType->questions()->max('sort_order') + 1),
            'is_active' => $request->validated('is_active') ?? true,
        ]);

        ActivityLogger::log('verification_question.created', $question, ['document_type_id' => $documentType->id]);

        return ApiResponse::success('Pergunta criada.', ['question' => (new AdminQuestionResource($question))->resolve()], 201);
    }

    public function update(VerificationQuestionRequest $request, DocumentTypeQuestion $question): JsonResponse
    {
        $data = $request->validated();

        if (isset($data['question'])) {
            $data['question'] = trim($data['question']);
        }

        $question->fill($data)->save();

        // Só o que mudou (os textos das perguntas não são dados pessoais, mas basta saber quais campos).
        ActivityLogger::log('verification_question.updated', $question, ['fields' => array_keys($question->getChanges())]);

        return ApiResponse::success('Pergunta actualizada.', ['question' => (new AdminQuestionResource($question))->resolve()]);
    }

    public function destroy(DocumentTypeQuestion $question): JsonResponse
    {
        ActivityLogger::log('verification_question.deleted', $question, ['document_type_id' => $question->document_type_id]);
        $question->delete();

        return ApiResponse::success('Pergunta eliminada.');
    }
}
