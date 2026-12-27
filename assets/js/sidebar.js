(function () {
  const { registerPlugin } = wp.plugins;
  const PluginSidebar = wp.editor.PluginSidebar || wp.editPost.PluginSidebar;
  const PluginSidebarMoreMenuItem = wp.editor.PluginSidebarMoreMenuItem || wp.editPost.PluginSidebarMoreMenuItem;
  const PluginPostStatusInfo = wp.editor.PluginPostStatusInfo || wp.editPost.PluginPostStatusInfo;
  const PluginPrePublishPanel = wp.editor.PluginPrePublishPanel || wp.editPost.PluginPrePublishPanel;
  const { PanelBody, CheckboxControl, Notice, Button } = wp.components;
  const { Fragment, createElement: el, useEffect, useMemo, useRef, useState } = wp.element;
  const { useSelect, useDispatch } = wp.data;
  const { __, _n, sprintf } = wp.i18n;
  const apiFetch = wp.apiFetch;
  const manualReviewField = 'ediworman_manual_review';
  const rawEditableText = (value) => typeof value === 'string' ? value : value?.raw || '';

  const UUID_PATTERN =
    /^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

  const getChecklistData = () => {
    const rawData = window.EDIWORMAN_CHECKLIST_DATA || {};
    const templateMode = rawData.templateMode === 'v2' ? 'v2' : 'legacy';
    const rawItems = Array.isArray(rawData.items) ? rawData.items : [];
    const builtInAutomaticRequirements = new Set([
      'featured_image',
      'excerpt',
      'minimum_word_count',
      'maximum_word_count',
      'minimum_internal_link_count',
      'taxonomy_presence',
      'minimum_category_count',
      'maximum_category_count',
      'minimum_tag_count',
      'maximum_tag_count',
      'image_alt_text',
    ]);

    const items = rawItems
      .map((item) => {
        if (!item || typeof item !== 'object') {
          return null;
        }

        const label =
          typeof item.label === 'string' ? item.label.trim() : '';
        if (!label) {
          return null;
        }

        const required = item.required !== false;
        const rawId = typeof item.id === 'string' ? item.id.trim() : '';
        const id = rawId && UUID_PATTERN.test(rawId) ? rawId.toLowerCase() : '';
        const description =
          typeof item.description === 'string' ? item.description.trim() : '';
        const url = typeof item.url === 'string' ? item.url.trim() : '';

        if (templateMode === 'v2' && !id) {
          return null;
        }

        return {
          id,
          label,
          description,
          url,
          required,
        };
      })
      .filter(Boolean);

    const automaticRequirements = Array.isArray(rawData.automaticRequirements)
      ? rawData.automaticRequirements
          .map((rule) => {
            if (
              !rule ||
              typeof rule !== 'object' ||
              typeof rule.key !== 'string' ||
              (!builtInAutomaticRequirements.has(rule.key) &&
                !/^[a-z][a-z0-9_-]{1,31}\/[a-z][a-z0-9_-]{1,63}$/.test(rule.key)) ||
              typeof rule.label !== 'string' ||
              !rule.label.trim()
            ) {
              return null;
            }

            const normalizedRule = {
              id: rule.key,
              key: rule.key,
              label: rule.label.trim(),
              builtin: rule.builtin === true,
              hasClientEvaluator: rule.hasClientEvaluator === true,
              config:
                rule.config && typeof rule.config === 'object'
                  ? rule.config
                  : { enabled: true },
            };

            if (rule.key === 'minimum_word_count') {
              const minimum = parseInt(rule.minimum, 10);
              normalizedRule.minimum =
                !Number.isNaN(minimum) && minimum > 0 ? minimum : 300;
            }
            if (rule.key === 'maximum_word_count') {
              const maximum = parseInt(rule.maximum, 10);
              normalizedRule.maximum = !Number.isNaN(maximum) && maximum > 0 ? maximum : 1000;
            }
            if (rule.key === 'minimum_internal_link_count') {
              const minimum = Number(rule.minimum);
              normalizedRule.minimum = Number.isInteger(minimum) && minimum >= 1 && minimum <= 100000 ? minimum : 1;
            }
            if (/^(minimum|maximum)_(category|tag)_count$/.test(rule.key)) {
              normalizedRule.taxonomy = rule.taxonomy === 'category' ? 'category' : 'post_tag';
              const bound = rule.key.startsWith('minimum_') ? 'minimum' : 'maximum';
              const value = Number(rule[bound]);
              normalizedRule[bound] = Number.isInteger(value) && value >= (bound === 'minimum' ? 1 : 0) && value <= 100000
                ? value : (bound === 'minimum' ? 1 : 5);
            }

            return normalizedRule;
          })
          .filter(Boolean)
      : [];

    const taxonomyRestBases = Array.isArray(rawData.taxonomyRestBases)
      ? rawData.taxonomyRestBases.filter(
          (restBase) =>
            typeof restBase === 'string' && /^[a-z0-9_-]+$/.test(restBase),
        )
      : [];

	const savedAutomaticResults = Array.isArray(rawData.savedAutomaticResults)
	  ? rawData.savedAutomaticResults
	      .filter(
	        (result) =>
	          result &&
	          typeof result === 'object' &&
	          typeof result.key === 'string' &&
	          ['pass', 'fail'].includes(result.status),
	      )
	      .map((result) => ({
	        key: result.key,
	        status: result.status,
	        passed: result.status === 'pass',
	        message: typeof result.message === 'string' ? result.message : '',
	      }))
	  : [];

    return {
      templateMode,
      items,
      manualReview: rawData.manualReview || null,
      postRestPath: rawData.postRestPath || '',
      publicationPolicy: {
        mode: rawData.publicationPolicy?.mode === 'block' ? 'block' : 'advisory',
        missingTemplate: rawData.publicationPolicy?.missingTemplate === true,
        scheduledHeld: rawData.publicationPolicy?.scheduledHeld === true,
      },
      automaticRequirements,
      unavailableChecksMessage: typeof rawData.unavailableChecksMessage === 'string'
        ? rawData.unavailableChecksMessage : '',
      internalLinkContext: rawData.internalLinkContext || {},
      imageAltContext: rawData.imageAltContext || {},
      taxonomyRestBases,
      taxonomyRestFields: rawData.taxonomyRestFields && typeof rawData.taxonomyRestFields === 'object'
        ? Object.fromEntries(Object.entries(rawData.taxonomyRestFields).filter(([taxonomy, field]) =>
          ['category', 'post_tag'].includes(taxonomy) && (field === null || (typeof field === 'string' && field.length > 0))))
        : {},
	  savedAutomaticResults,
	  ruleResultsRestPath:
	    typeof rawData.ruleResultsRestPath === 'string'
	      ? rawData.ruleResultsRestPath
	      : '',
	  ruleMessages:
	    rawData.ruleMessages && typeof rawData.ruleMessages === 'object'
	      ? rawData.ruleMessages
	      : {},
    };
  };

  const checklistData = getChecklistData();
  let confirmedReview = checklistData.manualReview;
  let recoveryError = null;
  let onRecoveryError = null;

  if (checklistData.postRestPath && confirmedReview?.save_base) {
    apiFetch.use((options, next) => {
      const method = (options.method || 'GET').toUpperCase();
      const path = options.path?.split('?')[0].replace(/\/$/, '');
      const parentPath = checklistData.postRestPath;
      const isAutosave = path === parentPath + '/autosaves';
      if (!['POST', 'PUT', 'PATCH'].includes(method) || (path !== parentPath && !isAutosave)) {
        return next(options);
      }
      if (recoveryError) {
        return Promise.reject(recoveryError);
      }

      const intent = isAutosave ? {} : options.data?.[manualReviewField];
      return next({
        ...options,
        data: {
          ...options.data,
          [manualReviewField]: { ...intent, save_base: confirmedReview.save_base },
        },
      }).then((post) => {
        // Core only returns the parent review on an autosave that wrote the parent.
        if (post?.[manualReviewField]?.save_base) {
          confirmedReview = post[manualReviewField];
        }
        return post;
      }).catch((error) => {
        if (error?.code === 'ediworman_publication_blocked' && error.data?.review?.save_base) {
          confirmedReview = error.data.review;
        }
        if (
          ['ediworman_review_conflict', 'ediworman_review_not_saved'].includes(error?.code) ||
          (error?.code === 'ediworman_save_unavailable' && error.data?.post_write === 'uncertain')
        ) {
          // A conflict response never rebases the local post or review.
          recoveryError = error;
          onRecoveryError?.(error);
        }
        throw error;
      });
    });
  }
  const automaticRuleKeys = new Set(
    checklistData.automaticRequirements.map((rule) => rule.key),
  );

  const getFeedbackData = () => {
    const rawData = window.EDIWORMAN_CHECKLIST_DATA || {};
    const feedback =
      rawData.feedback && typeof rawData.feedback === 'object'
        ? rawData.feedback
        : {};

    return {
      eligible: feedback.eligible === true,
      reviewUrl:
        typeof feedback.reviewUrl === 'string' ? feedback.reviewUrl : '',
      ajaxUrl: typeof feedback.ajaxUrl === 'string' ? feedback.ajaxUrl : '',
      ajaxAction:
        typeof feedback.ajaxAction === 'string' ? feedback.ajaxAction : '',
      nonce: typeof feedback.nonce === 'string' ? feedback.nonce : '',
    };
  };

  const feedbackData = getFeedbackData();

  const hasCustomEvaluator = checklistData.automaticRequirements.some(
    (rule) => !rule.builtin && rule.hasClientEvaluator,
  );
  let lastImageContent;
  let lastContentImages;
  const getContentImages = (content) => {
    if (content === lastImageContent) return lastContentImages;
    lastImageContent = content;
    try {
      lastContentImages = window.EDIWORMAN_IMAGE_ALT.collect(content, checklistData.imageAltContext.lightboxDefault).map((image, index) => ({
        ...image,
        source: sprintf(
          /* translators: %d: image position in post content. */
          __('Content image %d', 'editorial-workflow-manager'),
          index + 1,
        ),
      }));
    } catch (error) {
      lastContentImages = null;
    }
    return lastContentImages;
  };

  // Preserve the image data supplied to existing custom client evaluators.
  const getImagesFromHtml = (html) => {
    if (typeof html !== 'string' || !html) {
      return [];
    }

    const imageTags = html.match(/<img\b[^>]*>/gi) || [];

    return imageTags.map((imageTag) => {
      const idMatch = imageTag.match(/\bwp-image-(\d+)\b/i);
      const altMatch = imageTag.match(/\balt\s*=\s*(["'])([\s\S]*?)\1/i);
      return {
        id: idMatch ? parseInt(idMatch[1], 10) : 0,
        alt: altMatch ? altMatch[2] : '',
      };
    });
  };

  const collectImagesFromBlocks = (blocks, images) => {
    if (!Array.isArray(blocks)) {
      return;
    }

    blocks.forEach((block) => {
      if (!block || typeof block !== 'object') {
        return;
      }

      if (block.name === 'core/image') {
        const attributes = block.attributes || {};
        const htmlImage = getImagesFromHtml(block.originalContent || '')[0] || {
          id: 0,
          alt: '',
        };
        images.push({
          id: Number.isInteger(attributes.id) ? attributes.id : htmlImage.id,
          alt:
            typeof attributes.alt === 'string' ? attributes.alt : htmlImage.alt,
        });
        return;
      }

      images.push(...getImagesFromHtml(block.originalContent || ''));

      if (Array.isArray(block.innerBlocks) && block.innerBlocks.length) {
        collectImagesFromBlocks(block.innerBlocks, images);
      }
    });
  };

  const getProviderImages = (content) => {
    const images = [];

    try {
      collectImagesFromBlocks(wp.blocks.parse(content || ''), images);
    } catch (error) {
      return getImagesFromHtml(content || '');
    }

    return images.map((image, index) => ({
      ...image,
      source: sprintf(
        /* translators: %d: image position in post content */
        __('Content image %d', 'editorial-workflow-manager'),
        index + 1,
      ),
    }));
  };

  const stripMarkup = (html) => {
    html = html.replace(/<(script|style)[^>]*?>[\s\S]*?<\/\1>/gi, '').replace(/\0/g, '');
    // Like PHP strip_tags(), tags concatenate adjacent text rather than add spaces.
    let stripped = '';
    for (let i = 0; i < html.length; i++) {
      if (html[i] !== '<' || /\s/.test(html[i + 1] || '')) {
        stripped += html[i];
        continue;
      }
      if (html.startsWith('<!--', i)) {
        const end = html.indexOf('-->', i + 4);
        i = end < 0 ? html.length : end + 2;
        continue;
      }
      let quote = '';
      let depth = 1;
      const processingInstruction = html[i + 1] === '?';
      while (++i < html.length) {
        const character = html[i];
        if (quote) {
          if (character === quote) quote = '';
        } else if (character === '"' || character === "'") {
          quote = character;
        } else if (processingInstruction) {
          if (character === '>' && html[i - 1] === '?') break;
        } else if (character === '<') {
          depth++;
        } else if (character === '>' && --depth === 0) {
          break;
        }
      }
    }
    return stripped;
  };

  const countWords = (content) => {
    const stripped = stripMarkup(String(content || '').replace(/\[[^\]]*\]/g, ' '));
    const entities = window.EDIWORMAN_CHECKLIST_DATA?.wordCountEntities || {};
    const text = stripped.replace(/&(?:#[xX][0-9a-fA-F]+|#[0-9]+|[a-zA-Z][a-zA-Z0-9]*);/g, (entity) => {
      if (Object.prototype.hasOwnProperty.call(entities, entity)) return entities[entity];
      if (!entity.startsWith('&#')) return entity;
      const hex = entity[2].toLowerCase() === 'x';
      const point = parseInt(entity.slice(hex ? 3 : 2, -1), hex ? 16 : 10);
      // ENT_QUOTES uses HTML 4 decoding, not the browser's HTML 5 replacements.
      if (point < 1 || point > 0x10ffff || (point < 32 && ![9, 10, 13].includes(point)) ||
          (point >= 0x7f && point <= 0x9f) || (point >= 0xd800 && point <= 0xdfff)) return entity;
      return String.fromCodePoint(point);
    });
    const matches = text.match(/[\p{L}\p{N}]+(?:[\u2019'-][\p{L}\p{N}]+)*/gu);
    return matches ? matches.length : 0;
  };

  const evaluateAutomaticRequirements = (state, savedResults, internalLinkCount) => {
    const { automaticRequirements } = checklistData;
    const wordCount = automaticRuleKeys.has('minimum_word_count') || automaticRuleKeys.has('maximum_word_count')
      ? countWords(state.content) : 0;
    const taxonomyCounts = {};
    automaticRequirements.forEach((rule) => {
      if (!rule.taxonomy || Object.prototype.hasOwnProperty.call(taxonomyCounts, rule.taxonomy)) return;
      const field = checklistData.taxonomyRestFields[rule.taxonomy];
      const terms = field ? state.taxonomyTerms[field] : null;
      taxonomyCounts[rule.taxonomy] = Array.isArray(terms)
        ? new Set(terms.map(Number).filter((id) => Number.isInteger(id) && id > 0)).size : null;
    });
	const savedResultsByKey = new Map(
	  savedResults.map((result) => [result.key, result]),
	);
    const imageSummary = { decorative: 0, missing: [], invalid: [] };
    if (automaticRuleKeys.has('image_alt_text') && !state.imageScanFailed) {
      const imageAlt = window.EDIWORMAN_IMAGE_ALT;
      state.images.forEach((image) => {
        const status = image === state.featuredImage
          ? (imageAlt.hasAlt(stripMarkup(state.mediaAlts[image.id] || ''), false) ? 'pass' : 'missing')
          : imageAlt.status(image);
        if (status === 'decorative') {
          imageSummary.decorative += 1;
        } else if (status !== 'pass') {
          imageSummary[status].push(image.source);
        }
      });
    }

    return automaticRequirements.map((rule) => {
      let passed = false;
      let message = '';
	  let status = 'fail';
	  let serverOnly = false;

      if (rule.taxonomy) {
        const count = taxonomyCounts[rule.taxonomy];
        if (count === null || !rule.hasClientEvaluator) {
          const savedResult = savedResultsByKey.get(rule.key);
          serverOnly = true;
          passed = savedResult?.status === 'pass';
          message = savedResult?.message || __('This requirement could not be evaluated. Contact a site administrator.', 'editorial-workflow-manager');
        } else {
          const minimum = rule.key.startsWith('minimum_');
          const limit = minimum ? rule.minimum : rule.maximum;
          passed = minimum ? count >= limit : count <= limit;
          const messages = {
            /* translators: 1: actual category count, 2: minimum category count. */
            minimum_category_count: _n('%1$d category; minimum %2$d.', '%1$d categories; minimum %2$d.', count, 'editorial-workflow-manager'),
            /* translators: 1: actual category count, 2: maximum category count. */
            maximum_category_count: _n('%1$d category; maximum %2$d.', '%1$d categories; maximum %2$d.', count, 'editorial-workflow-manager'),
            /* translators: 1: actual tag count, 2: minimum tag count. */
            minimum_tag_count: _n('%1$d tag; minimum %2$d.', '%1$d tags; minimum %2$d.', count, 'editorial-workflow-manager'),
            /* translators: 1: actual tag count, 2: maximum tag count. */
            maximum_tag_count: _n('%1$d tag; maximum %2$d.', '%1$d tags; maximum %2$d.', count, 'editorial-workflow-manager'),
          };
          const guidance = {
            minimum_category_count: __('Assign more categories to meet the minimum.', 'editorial-workflow-manager'),
            maximum_category_count: __('Remove categories to meet the maximum.', 'editorial-workflow-manager'),
            minimum_tag_count: __('Assign more tags to meet the minimum.', 'editorial-workflow-manager'),
            maximum_tag_count: __('Remove tags to meet the maximum.', 'editorial-workflow-manager'),
          };
          message = sprintf(messages[rule.key], count, limit) + (passed ? '' : ` ${guidance[rule.key]}`);
        }
      } else switch (rule.key) {
        case 'minimum_internal_link_count': {
          if (internalLinkCount === null) {
            passed = false;
            message = __('Internal links could not be checked. Save again or contact a site administrator.', 'editorial-workflow-manager');
            break;
          }
          passed = internalLinkCount >= rule.minimum;
          message = sprintf(
            /* translators: 1: actual unique internal-link count, 2: required minimum count. */
            _n('%1$d unique internal link; minimum %2$d.', '%1$d unique internal links; minimum %2$d.', internalLinkCount, 'editorial-workflow-manager'),
            internalLinkCount, rule.minimum,
          );
          if (!passed) message += ' ' + __('Add links to other destinations on this site.', 'editorial-workflow-manager');
          break;
        }
        case 'featured_image':
          passed = state.featuredMediaId > 0;
          message = passed
            ? __('Featured image detected.', 'editorial-workflow-manager')
            : __('Add a featured image.', 'editorial-workflow-manager');
          break;
        case 'excerpt':
          passed = !!state.excerpt.replace(/<[^>]*>/g, '').trim();
          message = passed
            ? __('Excerpt detected.', 'editorial-workflow-manager')
            : __('Add a manual excerpt.', 'editorial-workflow-manager');
          break;
        case 'minimum_word_count': {
          passed = wordCount >= rule.minimum;
          message = sprintf(
            /* translators: 1: current word count, 2: required minimum word count */
            __('%1$d of %2$d required words.', 'editorial-workflow-manager'),
            wordCount,
            rule.minimum,
          );
          break;
        }
        case 'maximum_word_count': {
          passed = wordCount <= rule.maximum;
          const maximumMessage = passed
            /* translators: 1: current word count, 2: allowed maximum word count. */
            ? __('%1$d words; maximum %2$d.', 'editorial-workflow-manager')
            /* translators: 1: current word count, 2: allowed maximum word count. */
            : __('%1$d words; maximum %2$d. Shorten the content to meet the limit.', 'editorial-workflow-manager');
          message = sprintf(maximumMessage, wordCount, rule.maximum);
          break;
        }
        case 'taxonomy_presence':
          passed = Object.values(state.taxonomyTerms).some(
            (terms) => Array.isArray(terms) && terms.length > 0,
          );
          message = passed
            ? __('Category or tag detected.', 'editorial-workflow-manager')
            : __('Assign at least one category or tag.', 'editorial-workflow-manager');
          break;
        case 'image_alt_text': {
          if (state.imageScanFailed) {
            message = checklistData.ruleMessages.evaluationError;
            break;
          }
          passed = !imageSummary.missing.length && !imageSummary.invalid.length;
          const messages = [];
          if (imageSummary.missing.length) {
            messages.push(sprintf(
              /* translators: %s: locations of images missing alternative text. */
              __('Add alternative text to: %s.', 'editorial-workflow-manager'),
              imageSummary.missing.join(', '),
            ));
          }
          if (imageSummary.invalid.length) {
            messages.push(sprintf(
              /* translators: %s: locations of images with inconsistent decorative settings. */
              __('Review decorative settings for: %s. Use empty alternative text on an unlinked image with lightbox disabled, or clear the decorative setting and add alternative text.', 'editorial-workflow-manager'),
              imageSummary.invalid.join(', '),
            ));
          }
          messages.push(sprintf(
            /* translators: 1: number of decorative images, 2: number of images that need attention. */
            __('Decorative images: %1$d. Images needing attention: %2$d.', 'editorial-workflow-manager'),
            imageSummary.decorative,
            imageSummary.missing.length + imageSummary.invalid.length,
          ));
          message = messages.join(' ');
          break;
        }
		default: {
		  const clientResult =
		    rule.hasClientEvaluator && window.EDIWORMAN_RULES
		      ? window.EDIWORMAN_RULES.evaluate(rule.key, {
		          rule,
		          config: rule.config,
		          post: state.post,
		          meta: state.meta,
		          content: state.content,
		          excerpt: state.excerpt,
		          featuredMediaId: state.featuredMediaId,
		          images: state.providerImages,
		          mediaAlts: state.mediaAlts,
		          taxonomyTerms: state.taxonomyTerms,
		          select: state.select,
		        })
		      : null;

		  if (clientResult) {
		    status = clientResult.status;
		    passed = status === 'pass';
		    message = clientResult.message;
		  } else {
		    const savedResult = savedResultsByKey.get(rule.key);
		    serverOnly = true;
		    status = savedResult ? savedResult.status : 'fail';
		    passed = status === 'pass';
		    message = savedResult
		      ? savedResult.message
		      : checklistData.ruleMessages.evaluationError ||
		        __('This requirement could not be evaluated. Contact a site administrator.', 'editorial-workflow-manager');
		  }
		  break;
		}
      }

	  if (rule.builtin) {
	    status = passed ? 'pass' : 'fail';
	  }

	  return { ...rule, status, passed, message, serverOnly };
	}).filter((result) => result.status !== 'not_applicable');
  };

  const getChecklistSummary = ({
    templateMode,
    items,
    manualChecked,
    automaticResults,
  }) => {
    let totalItems = 0;
    let doneItems = 0;
    let requiredTotal = 0;
    let requiredDone = 0;

    items.forEach((item) => {
      const isRequired = templateMode === 'legacy' ? true : item.required !== false;
      const isChecked = manualChecked.has(templateMode === 'v2' ? item.id : item.label);

      totalItems += 1;
      if (isChecked) {
        doneItems += 1;
      }

      if (isRequired) {
        requiredTotal += 1;
        if (isChecked) {
          requiredDone += 1;
        }
      }
    });

    const optionalTotal = Math.max(0, totalItems - requiredTotal);
    const optionalDone = Math.max(0, doneItems - requiredDone);

    automaticResults.forEach((result) => {
      totalItems += 1;
      requiredTotal += 1;
      if (result.passed) {
        doneItems += 1;
        requiredDone += 1;
      }
    });

    const missingRequired = Math.max(0, requiredTotal - requiredDone);
    const readinessBoolean = requiredTotal === 0 || missingRequired === 0;

    return {
      totalItems,
      doneItems,
      requiredTotal,
      requiredDone,
      missingRequired,
      readinessBoolean,
      optionalTotal,
      optionalDone,
      automaticResults,
      hasRequirements: totalItems > 0,
    };
  };

  const useEditorState = () =>
    useSelect((select) => {
      const editor = select('core/editor');
      const hasAutomaticRequirements = automaticRuleKeys.size > 0;
      const hasManualItems = checklistData.items.length > 0;
      const needsContent = hasCustomEvaluator ||
        hasManualItems ||
        automaticRuleKeys.has('minimum_word_count') ||
        automaticRuleKeys.has('maximum_word_count') ||
        automaticRuleKeys.has('minimum_internal_link_count') ||
        automaticRuleKeys.has('image_alt_text');
      const rawContent = needsContent
        ? editor.getEditedPostAttribute('content')
        : '';
      const content =
        typeof rawContent === 'string'
          ? rawContent
          : rawContent && typeof rawContent.raw === 'string'
            ? rawContent.raw
            : '';
      const checkImageAlt = automaticRuleKeys.has('image_alt_text');
      const featuredMediaId = parseInt(
        hasAutomaticRequirements && (hasCustomEvaluator || automaticRuleKeys.has('featured_image') || checkImageAlt)
          ? editor.getEditedPostAttribute('featured_media')
          : 0,
        10,
      );
      const contentImages = checkImageAlt ? getContentImages(content) : [];
      const featuredImage = featuredMediaId > 0
        ? { id: featuredMediaId, alt: '', source: __('Featured image', 'editorial-workflow-manager') }
        : null;
      const images = featuredImage ? [featuredImage, ...(contentImages || [])] : (contentImages || []);
      const providerContentImages = checkImageAlt && hasCustomEvaluator ? getProviderImages(content) : [];
      const providerImages = featuredImage ? [featuredImage, ...providerContentImages] : providerContentImages;
      const mediaAlts = {};
      if (checkImageAlt) {
        const core = select('core');
        const mediaImages = hasCustomEvaluator ? providerImages : (featuredImage ? [featuredImage] : []);
        mediaImages.forEach((image) => {
          if (image.id > 0 && mediaAlts[image.id] === undefined) {
            const media = core.getMedia(image.id);
            mediaAlts[image.id] = media && typeof media.alt_text === 'string' ? media.alt_text : '';
          }
        });
      }

      const taxonomyTerms = {};
      if (automaticRuleKeys.has('taxonomy_presence')) {
        checklistData.taxonomyRestBases.forEach((restBase) => {
          const terms = editor.getEditedPostAttribute(restBase);
          taxonomyTerms[restBase] = Array.isArray(terms) ? terms : [];
        });
      }
      if (checklistData.automaticRequirements.some((rule) => rule.taxonomy)) {
        Object.values(checklistData.taxonomyRestFields).forEach((restField) => {
          if (!restField) return;
          const terms = editor.getEditedPostAttribute(restField);
          // Undefined means the field is unavailable, not an empty selection.
          taxonomyTerms[restField] = Array.isArray(terms) ? terms : null;
        });
      }

	  const rawExcerpt = hasAutomaticRequirements || hasManualItems
        ? editor.getEditedPostAttribute('excerpt')
        : '';
      const excerpt =
        typeof rawExcerpt === 'string'
          ? rawExcerpt
          : rawExcerpt && typeof rawExcerpt.raw === 'string'
            ? rawExcerpt.raw
            : '';

      const post = editor.getCurrentPost();
      const postEdits = hasManualItems ? editor.getPostEdits() : {};
      const bodyEdited = hasManualItems && editor.isEditedPostDirty() &&
        (Object.prototype.hasOwnProperty.call(postEdits, 'content') ||
          Object.prototype.hasOwnProperty.call(postEdits, 'blocks'));
      return {
        meta: editor.getEditedPostAttribute('meta') || {},
        post,
        manualReview: hasManualItems
          ? {
            state: editor.getEditedPostAttribute(manualReviewField) || checklistData.manualReview,
            saved: confirmedReview,
            title: rawEditableText(editor.getEditedPostAttribute('title')),
            excerpt,
            content,
            visibleContent: bodyEdited ? content : rawEditableText(post.content),
          }
          : null,
		saveError: select('core').getLastEntitySaveError(
		  'postType', editor.getCurrentPostType(), editor.getCurrentPostId(),
		),
		saveSucceeded:
		  !editor.isSavingPost() &&
		  !editor.isAutosavingPost() &&
		  editor.didPostSaveRequestSucceed(),
        automaticState: {
          permalink: automaticRuleKeys.has('minimum_internal_link_count') && typeof editor.getPermalink === 'function'
            ? editor.getPermalink() || checklistData.internalLinkContext.postUrl
            : checklistData.internalLinkContext.postUrl,
		  select,
		  meta: editor.getEditedPostAttribute('meta') || {},
		  post: editor.getCurrentPost(),
          content,
          excerpt,
          featuredMediaId:
            !Number.isNaN(featuredMediaId) && featuredMediaId > 0
              ? featuredMediaId
              : 0,
          images,
          featuredImage,
          providerImages,
          imageScanFailed: contentImages === null,
          mediaAlts,
          taxonomyTerms,
        },
      };
    }, []);

  const useChecklist = (manualReview, automaticState, savedAutomaticResults) => {
    const { templateMode, items } = checklistData;
    const state = manualReview?.state;
    const marks = useMemo(() => new Set(state?.items || []), [state?.items]);
    const comparedContent = state?.action ? manualReview?.content : manualReview?.visibleContent;
    const visibleVersion = useMemo(
      () => manualReview && window.EDIWORMAN_REVIEW_VERSION(
        manualReview.title, comparedContent, manualReview.excerpt,
      ),
      [manualReview?.title, comparedContent, manualReview?.excerpt],
    );
    const needsRecheck = marks.size > 0 &&
      (!state.current || state.version !== visibleVersion);
    const itemKey = (item) => templateMode === 'v2' ? item.id : item.label;

    const { editPost } = useDispatch('core/editor');

    const internalLinkCount = useMemo(() => {
      if (!automaticRuleKeys.has('minimum_internal_link_count')) return 0;
      try {
        return window.EDIWORMAN_INTERNAL_LINKS.count(
          automaticState.content,
          checklistData.internalLinkContext.homeUrl,
          automaticState.permalink,
          checklistData.internalLinkContext.entities,
        );
      } catch (error) {
        return null;
      }
    }, [automaticState.content, automaticState.permalink]);

    const automaticResults = useMemo(
	  () => evaluateAutomaticRequirements(automaticState, savedAutomaticResults, internalLinkCount),
	  [automaticState, savedAutomaticResults, internalLinkCount],
    );

    const summary = useMemo(
      () =>
        getChecklistSummary({
          templateMode,
          items,
          manualChecked: needsRecheck ? new Set() : marks,
          automaticResults,
        }),
      [
        templateMode,
        items,
        marks,
        needsRecheck,
        automaticResults,
      ],
    );

    const editReview = (checked, action) => {
      if (!manualReview?.saved || recoveryError) return;
      const version = window.EDIWORMAN_REVIEW_VERSION(
        manualReview.title, manualReview.content, manualReview.excerpt,
      );
      editPost({
        [manualReviewField]: {
          template: manualReview.saved.template,
          version,
          base: manualReview.saved.base,
          save_base: manualReview.saved.save_base,
          items: checked,
          current: true,
          action,
        },
      });
    };

    const toggleItem = (item) => {
      if (needsRecheck) return;
      const key = itemKey(item);
      const checked = new Set(marks);
      if (checked.has(key)) {
        checked.delete(key);
      } else {
        checked.add(key);
      }
      editReview(Array.from(checked), state?.action === 'reset' ? 'reset' : 'edit');
    };

    return {
      templateMode,
      items,
      isMarked: (item) => marks.has(itemKey(item)),
      isChecked: (item) => !needsRecheck && marks.has(itemKey(item)),
      needsRecheck,
      startRecheck: () => editReview([], 'reset'),
      toggleItem,
      ...summary,
    };
  };

  const usePostInfo = (meta, post) => {
    let lastEditorId = null;
    if (
      meta._ediworman_last_editor !== undefined &&
      meta._ediworman_last_editor !== null
    ) {
      const parsed = parseInt(meta._ediworman_last_editor, 10);
      if (!Number.isNaN(parsed) && parsed > 0) {
        lastEditorId = parsed;
      }
    }

    const fallbackAuthorId = post && post.author ? post.author : null;
    const userIdToShow = lastEditorId || fallbackAuthorId;

    const user = useSelect(
      (select) => {
        if (!userIdToShow) {
          return null;
        }
        return select('core').getUser(userIdToShow);
      },
      [userIdToShow],
    );

    let lastUpdatedTimeText = null;
    if (post && post.modified) {
      const dateObject = new Date(post.modified);
      if (!Number.isNaN(dateObject.getTime())) {
        lastUpdatedTimeText = dateObject.toLocaleString();
      }
    }

    if (!user || !user.name) {
      return { lastUpdatedText: null, lastUpdatedTimeText: null };
    }

    return {
      lastUpdatedText: sprintf(
        /* translators: %s: user display name */
        __('Last updated by %s', 'editorial-workflow-manager'),
        user.name,
      ),
      lastUpdatedTimeText,
    };
  };

  const ReviewPrompt = () => {
    const [isVisible, setIsVisible] = useState(feedbackData.eligible);
    const [isBusy, setIsBusy] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');

    if (!isVisible) {
      return null;
    }

    const updatePreference = async (promptAction) => {
      if (
        isBusy ||
        !feedbackData.ajaxUrl ||
        !feedbackData.ajaxAction ||
        !feedbackData.nonce
      ) {
        return;
      }

      setIsBusy(true);
      setErrorMessage('');

      const requestBody = new URLSearchParams({
        action: feedbackData.ajaxAction,
        nonce: feedbackData.nonce,
        prompt_action: promptAction,
      });

      try {
        const response = await window.fetch(feedbackData.ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          },
          body: requestBody.toString(),
        });
        const result = await response.json();

        if (!response.ok || !result || result.success !== true) {
          throw new Error('review-prompt-update-failed');
        }

        setIsVisible(false);
      } catch (error) {
        setErrorMessage(
          __('The review preference could not be saved. Please try again.', 'editorial-workflow-manager'),
        );
        setIsBusy(false);
      }
    };

    return el(
      Notice,
      {
        status: 'info',
        isDismissible: false,
        className: 'ediworman-review-prompt',
      },
      el(
        'p',
        null,
        el(
          'strong',
          null,
          __('Enjoying Editorial Workflow Manager?', 'editorial-workflow-manager'),
        ),
      ),
      el(
        'p',
        null,
        __('You have completed several editorial checklists. A WordPress.org review would help other teams discover the plugin.', 'editorial-workflow-manager'),
      ),
      errorMessage &&
        el(
          'p',
          { role: 'alert', className: 'ediworman-review-prompt__error' },
          errorMessage,
        ),
      el(
        'div',
        { className: 'ediworman-review-prompt__actions' },
        feedbackData.reviewUrl &&
          el(
            Button,
            {
              variant: 'primary',
              href: feedbackData.reviewUrl,
              target: '_blank',
              rel: 'noopener noreferrer',
              'aria-label': __('Leave a review (opens in a new tab)', 'editorial-workflow-manager'),
              onClick: () => setIsVisible(false),
            },
            __('Leave a review', 'editorial-workflow-manager'),
          ),
        el(
          Button,
          {
            variant: 'secondary',
            disabled: isBusy,
            onClick: () => updatePreference('snooze'),
          },
          __('Maybe later', 'editorial-workflow-manager'),
        ),
        el(
          Button,
          {
            variant: 'tertiary',
            disabled: isBusy,
            onClick: () => updatePreference('dismiss'),
          },
          __('Do not ask again', 'editorial-workflow-manager'),
        ),
      ),
    );
  };

  const PublicationPolicyNotice = ({ checklist, post }) => {
    const policy = checklistData.publicationPolicy;
    if (policy.mode !== 'block') {
      return null;
    }
    const isPublic = ['publish', 'private'].includes(post?.status);
    const missing = checklist.items
      .filter((item) => item.required && !checklist.isChecked(item))
      .map((item) => checklist.needsRecheck && checklist.isMarked(item)
        ? sprintf(
          /* translators: %s: checklist item label. */
          __('%s (needs rechecking)', 'editorial-workflow-manager'),
          item.label,
        )
        : item.label);
    checklist.automaticResults.forEach((result) => {
      if (!result.passed) {
        missing.push(`${result.label}: ${result.message}`);
      }
    });
    return el(
      Notice,
      { status: !isPublic && (missing.length || policy.missingTemplate) ? 'warning' : 'info', isDismissible: false },
      el('p', { role: 'status', 'aria-live': 'polite' },
        isPublic
          ? __('Block policy applies to first publication. This published or private post remains editable.', 'editorial-workflow-manager')
          : __('Block policy: complete required items before publishing or scheduling. Draft saving remains available. The server checks saved requirements before allowing publication; live results are provisional.', 'editorial-workflow-manager'),
      ),
      !isPublic && policy.missingTemplate && el('p', null,
        __('Ask an administrator to assign a valid checklist template or select Advisory publication.', 'editorial-workflow-manager'),
      ),
      !isPublic && policy.scheduledHeld && (missing.length > 0 || policy.missingTemplate) && el('p', null,
        __('Scheduled publication was held. Complete the requirements and publish or schedule this draft again.', 'editorial-workflow-manager'),
      ),
      !isPublic && missing.length > 0 && el('ul', null, missing.map((label, index) => el('li', { key: index }, label))),
    );
  };

  const UnavailableChecksNotice = () => {
    if (!checklistData.unavailableChecksMessage) return null;
    return el(
      Notice,
      { status: 'info', isDismissible: false },
      checklistData.unavailableChecksMessage,
    );
  };

  const SaveRecovery = ({ error, manualReview }) => {
    const [backup, setBackup] = useState('');
    const preserve = () => {
      const text = [manualReview.title, manualReview.excerpt, manualReview.content].join('\n\n');
      setBackup(text);
      window.navigator.clipboard?.writeText(text).catch(() => {});
    };
    const reload = () => {
      if (window.confirm(__('Load the latest saved version? Copy any unsaved edits you want to keep first.', 'editorial-workflow-manager'))) {
        window.location.reload();
      }
    };
    return el(
      Notice,
      { status: 'error', isDismissible: false },
      el('p', null, error.message),
      el('p', null, __('Preserve your edits, then reload the saved version and reconcile the content before rechecking the checklist.', 'editorial-workflow-manager')),
      el(Button, { variant: 'secondary', onClick: preserve }, __('Copy unsaved work', 'editorial-workflow-manager')),
      backup && el(
        'label',
        null,
        __('Your unsaved title, excerpt, and block markup', 'editorial-workflow-manager'),
        el('textarea', { className: 'widefat', value: backup, readOnly: true, rows: 6, onFocus: (event) => event.target.select() }),
      ),
      el(Button, { variant: 'secondary', onClick: reload }, __('Reload latest saved version', 'editorial-workflow-manager')),
    );
  };

  const SidebarContent = ({ checklist, meta, post, conflict, manualReview }) => {
    const {
      items,
      isMarked,
      needsRecheck,
      startRecheck,
      toggleItem,
      readinessBoolean,
      requiredDone,
      requiredTotal,
      missingRequired,
      optionalDone,
      optionalTotal,
      automaticResults,
      hasRequirements,
    } = checklist;

    const { lastUpdatedText, lastUpdatedTimeText } = usePostInfo(meta, post);
    const itemsRef = useRef(null);
    const focusAfterReset = useRef(false);
    const [reviewStarted, setReviewStarted] = useState(false);

    useEffect(() => {
      if (focusAfterReset.current && !needsRecheck) {
        focusAfterReset.current = false;
        itemsRef.current?.querySelector('input[type="checkbox"]')?.focus();
      }
    }, [reviewStarted, needsRecheck]);

    if (!hasRequirements) {
      return el(
        PanelBody,
        { title: __('Checklist', 'editorial-workflow-manager'), initialOpen: true },
        el(PublicationPolicyNotice, { checklist, post }),
        checklistData.unavailableChecksMessage
          ? el(UnavailableChecksNotice)
          : el(
            Notice,
            { status: 'info', isDismissible: false },
            __('No checklist requirements are configured for this post type.', 'editorial-workflow-manager'),
          ),
      );
    }

    const readinessLabel = readinessBoolean
      ? __('Ready', 'editorial-workflow-manager')
      : __('Incomplete', 'editorial-workflow-manager');

    const statusSummaryText =
      requiredTotal > 0
        ? sprintf(
            /* translators: 1: readiness status label, 2: required done count, 3: required total count */
            __('Status: %1$s. Required: %2$d/%3$d.', 'editorial-workflow-manager'),
            readinessLabel,
            requiredDone,
            requiredTotal,
          )
        : sprintf(
            /* translators: %s: checklist readiness status */
            __('Status: %s. No required items.', 'editorial-workflow-manager'),
            readinessLabel,
          );

    const missingRequiredText =
      !readinessBoolean && missingRequired > 0
        ? sprintf(
            /* translators: %d: missing required item count */
            __('Missing required: %d', 'editorial-workflow-manager'),
            missingRequired,
          )
        : '';

    const optionalProgressText =
      optionalTotal > 0
        ? sprintf(
            /* translators: 1: optional done count, 2: optional total count */
            __('Optional %1$d/%2$d', 'editorial-workflow-manager'),
            optionalDone,
            optionalTotal,
          )
        : '';

    return el(
      PanelBody,
      { title: __('Checklist', 'editorial-workflow-manager'), initialOpen: true },
      conflict && el(SaveRecovery, { error: conflict, manualReview }),
      el(PublicationPolicyNotice, { checklist, post }),
      !conflict && el(
        'div',
        { className: 'ediworman-checklist-status' },
        el(
          Notice,
          {
            status: readinessBoolean ? 'success' : 'warning',
            isDismissible: false,
            className: 'ediworman-checklist-status-summary',
          },
          el(
            'div',
            {
              role: 'status',
              'aria-live': 'polite',
              'aria-atomic': 'true',
            },
            el('p', null, statusSummaryText),
            missingRequiredText && el('p', null, missingRequiredText),
          ),
        ),
      ),
      el(UnavailableChecksNotice),
      needsRecheck && !conflict &&
        el(
          Notice,
          { status: 'warning', isDismissible: false },
          el('p', null, __('Content has changed since these items were checked. Start a fresh checklist and check each item again.', 'editorial-workflow-manager')),
          el(Button, {
            variant: 'secondary',
            onClick: () => {
              focusAfterReset.current = true;
              startRecheck();
              setReviewStarted(true);
            },
          }, __('Recheck manual items', 'editorial-workflow-manager')),
        ),
      el('p', { className: 'screen-reader-text', role: 'status' },
        reviewStarted && !needsRecheck
          ? __('Manual checklist restarted. Check each item again, then save the post.', 'editorial-workflow-manager')
          : '',
      ),
      optionalProgressText &&
        el(
          'p',
          { className: 'ediworman-checklist-optional-progress' },
          optionalProgressText,
        ),
      el(ReviewPrompt),
      items.length > 0 &&
        el(
          'fieldset',
          { className: 'ediworman-checklist-items', ref: itemsRef },
          el(
            'legend',
            { className: 'screen-reader-text' },
            __('Editorial checklist items', 'editorial-workflow-manager'),
          ),
          items.map((item) => {
          const itemKey = item.id || item.label;
          let label = item.required
            ? item.label
            : sprintf(
                /* translators: 1: item label, 2: optional marker */
                __('%1$s (%2$s)', 'editorial-workflow-manager'),
                item.label,
                __('Optional', 'editorial-workflow-manager'),
              );
          if (needsRecheck && isMarked(item)) {
            label = sprintf(
              /* translators: %s: checklist item label, including the optional indicator when applicable. */
              __('%s (needs rechecking)', 'editorial-workflow-manager'),
              label,
            );
          }
          const hasDetails = !!item.description || !!item.url;

          return el(
            'div',
            { className: 'ediworman-checklist-item', key: itemKey },
            el(CheckboxControl, {
              label,
              checked: isMarked(item),
              disabled: needsRecheck || !!conflict,
              onChange: () => toggleItem(item),
            }),
            hasDetails &&
              el(
                'details',
                { className: 'ediworman-checklist-item__details' },
                el(
                  'summary',
                  {
                    className: 'ediworman-checklist-item__summary',
                    'aria-label': sprintf(
                      /* translators: %s: checklist item label */
                      __('Details for %s', 'editorial-workflow-manager'),
                      item.label,
                    ),
                  },
                  __('Details', 'editorial-workflow-manager'),
                ),
                item.description &&
                  el(
                    'p',
                    { className: 'ediworman-checklist-item__description' },
                    item.description,
                  ),
                item.url &&
                  el(
                    'p',
                    { className: 'ediworman-checklist-item__reference' },
                    el(
                      'a',
                      {
                        className: 'ediworman-checklist-item__reference-link',
                        href: item.url,
                        target: '_blank',
                        rel: 'noopener noreferrer',
                        'aria-label': sprintf(
                          /* translators: %s: checklist item label */
                          __('Reference for %s (opens in a new tab)', 'editorial-workflow-manager'),
                          item.label,
                        ),
                      },
                      __('Reference', 'editorial-workflow-manager'),
                    ),
                  ),
              ),
          );
          }),
        ),
      automaticResults.length > 0 &&
        el(
          'fieldset',
          { className: 'ediworman-automatic-requirements' },
          el(
            'legend',
            { className: 'ediworman-automatic-requirements__legend' },
            __('Automatic requirements', 'editorial-workflow-manager'),
          ),
          automaticResults.map((result) =>
            el(
              'div',
              {
                className: result.passed
                  ? 'ediworman-automatic-requirement is-passed'
                  : 'ediworman-automatic-requirement is-failed',
                key: result.key,
              },
              el(
                'span',
                {
                  className: 'ediworman-automatic-requirement__icon',
                  'aria-hidden': 'true',
                },
                result.passed ? '\u2713' : '!',
              ),
              el(
                'div',
                { className: 'ediworman-automatic-requirement__content' },
                el('strong', null, result.label),
                el(
                  'span',
                  { className: 'screen-reader-text' },
                  result.passed
                    ? __('Passed.', 'editorial-workflow-manager')
                    : __('Needs attention.', 'editorial-workflow-manager'),
                ),
                el('p', null, result.message),
				result.serverOnly &&
				  el(
				    'p',
				    { className: 'description' },
				    checklistData.ruleMessages.saveToRefresh ||
				      __('Saved result. Save the post to refresh this requirement.', 'editorial-workflow-manager'),
				  ),
              ),
            ),
          ),
        ),
      lastUpdatedText &&
        el(
          'p',
          { className: 'ediworman-checklist-last-updated' },
          lastUpdatedTimeText
            ? sprintf(
                /* translators: 1: last updated by text, 2: datetime string */
                __('%1$s on %2$s', 'editorial-workflow-manager'),
                lastUpdatedText,
                lastUpdatedTimeText,
              )
            : lastUpdatedText,
        ),
    );
  };

  const ChecklistStatusInfo = ({ checklist }) => {
    const {
      hasRequirements,
      readinessBoolean,
      requiredDone,
      requiredTotal,
      missingRequired,
      optionalDone,
      optionalTotal,
    } = checklist;

    if (!hasRequirements) {
      return checklistData.unavailableChecksMessage
        ? el(PluginPostStatusInfo, null, el('span', null, checklistData.unavailableChecksMessage))
        : null;
    }

    const readinessLabel = readinessBoolean
      ? __('Ready', 'editorial-workflow-manager')
      : __('Incomplete', 'editorial-workflow-manager');

    let text = '';
    if (missingRequired > 0 && optionalTotal > 0) {
      text = sprintf(
        /* translators: 1: readiness label, 2: required done count, 3: required total count, 4: missing required count, 5: optional done count, 6: optional total count */
        __('%1$s. Required: %2$d/%3$d. Missing required: %4$d. Optional: %5$d/%6$d.', 'editorial-workflow-manager'),
        readinessLabel,
        requiredDone,
        requiredTotal,
        missingRequired,
        optionalDone,
        optionalTotal,
      );
    } else if (missingRequired > 0) {
      text = sprintf(
        /* translators: 1: readiness label, 2: required done count, 3: required total count, 4: missing required count */
        __('%1$s. Required: %2$d/%3$d. Missing required: %4$d.', 'editorial-workflow-manager'),
        readinessLabel,
        requiredDone,
        requiredTotal,
        missingRequired,
      );
    } else if (optionalTotal > 0) {
      text = sprintf(
        /* translators: 1: readiness label, 2: required done count, 3: required total count, 4: optional done count, 5: optional total count */
        __('%1$s. Required: %2$d/%3$d. Optional: %4$d/%5$d.', 'editorial-workflow-manager'),
        readinessLabel,
        requiredDone,
        requiredTotal,
        optionalDone,
        optionalTotal,
      );
    } else {
      text = sprintf(
        /* translators: 1: readiness label, 2: required done count, 3: required total count */
        __('%1$s. Required: %2$d/%3$d.', 'editorial-workflow-manager'),
        readinessLabel,
        requiredDone,
        requiredTotal,
      );
    }

    return el(
      PluginPostStatusInfo,
      null,
      el(
        'span',
        {
          className: readinessBoolean
            ? 'ediworman-checklist-post-status is-ready'
            : 'ediworman-checklist-post-status is-incomplete',
        },
        text,
        checklist.needsRecheck && ` ${__('Manual items need rechecking.', 'editorial-workflow-manager')}`,
        checklistData.unavailableChecksMessage && ` ${checklistData.unavailableChecksMessage}`,
      ),
    );
  };

  const ChecklistPrePublishPanel = ({ checklist, post }) => {
    const {
      hasRequirements,
      readinessBoolean,
      requiredDone,
      requiredTotal,
      missingRequired,
    } = checklist;

    const block = checklistData.publicationPolicy.mode === 'block';
    const showIncompleteWarning = !block && hasRequirements && !readinessBoolean;
    if (!block && !showIncompleteWarning && !checklistData.unavailableChecksMessage && !checklist.needsRecheck) {
      return null;
    }

    return el(
      PluginPrePublishPanel,
      {
        title: __('Editorial Checklist', 'editorial-workflow-manager'),
        initialOpen: true,
      },
      block && el(PublicationPolicyNotice, { checklist, post }),
      el(UnavailableChecksNotice),
      checklist.needsRecheck && el(
        'p',
        null,
        __('Open the Editorial Checklist and select Recheck manual items to review this version.', 'editorial-workflow-manager'),
      ),
      showIncompleteWarning &&
      el(
        Notice,
        {
          status: 'warning',
          isDismissible: false,
        },
        el(
          'p',
          {
            role: 'status',
            'aria-live': 'polite',
            'aria-atomic': 'true',
          },
          sprintf(
            /* translators: 1: missing required count, 2: required done count, 3: required total count */
            __('Incomplete: %1$d required item(s) missing (%2$d/%3$d complete). You can still publish, but review required items first.', 'editorial-workflow-manager'),
            missingRequired,
            requiredDone,
            requiredTotal,
          ),
        ),
      ),
    );
  };

  const EditorialChecklistPlugin = () => {
	const { meta, post, manualReview, automaticState, saveSucceeded, saveError } = useEditorState();
	const { editPost, lockPostSaving, unlockPostSaving, lockPostAutosaving, unlockPostAutosaving } = useDispatch('core/editor');
	const { enableComplementaryArea } = useDispatch('core/interface');
	const [conflict, setConflict] = useState(recoveryError);
	const [savedAutomaticResults, setSavedAutomaticResults] = useState(
	  checklistData.savedAutomaticResults,
	);

	// Core retains the attempted publication status after an unsuccessful save.
	// Restore only the server-confirmed held status, without losing edited work.
	useEffect(() => {
	  if (saveError?.code !== 'ediworman_publication_blocked') {
	    return;
	  }
	  const edits = {};
	  const heldStatus = saveError.data?.post_status;
	  if (heldStatus === 'draft' || heldStatus === 'pending') {
	    edits.status = heldStatus;
	  }
	  if (saveError.data?.review) {
	    edits[manualReviewField] = saveError.data.review;
	  }
	  editPost(edits, { undoIgnore: true });
	}, [saveError, editPost]);

	useEffect(() => {
	  onRecoveryError = setConflict;
	  if (recoveryError) setConflict(recoveryError);
	  return () => { onRecoveryError = null; };
	}, []);

	useEffect(() => {
	  if (!conflict) return;
	  const lock = 'ediworman-save-conflict';
	  lockPostSaving(lock);
	  lockPostAutosaving?.(lock);
	  const scope = wp.editor.PluginSidebar ? 'core' : 'core/edit-post';
	  enableComplementaryArea?.(scope, 'ediworman-checklist-plugin/ediworman-checklist-sidebar');
	  return () => {
	    unlockPostSaving(lock);
	    unlockPostAutosaving?.(lock);
	  };
	}, [conflict, lockPostSaving, unlockPostSaving, lockPostAutosaving, unlockPostAutosaving, enableComplementaryArea]);

	useEffect(() => {
	  if (
	    !saveSucceeded ||
	    !checklistData.ruleResultsRestPath ||
	    typeof apiFetch !== 'function'
	  ) {
	    return;
	  }

	  apiFetch({ path: checklistData.ruleResultsRestPath })
	    .then((response) => {
	      if (response && Array.isArray(response.results)) {
	        setSavedAutomaticResults(response.results);
	      }
	    })
	    .catch(() => {});
	}, [saveSucceeded]);

	const checklist = useChecklist(manualReview, automaticState, savedAutomaticResults);

    return el(
      Fragment,
      null,
      el(
        PluginSidebarMoreMenuItem,
        { target: 'ediworman-checklist-sidebar' },
        __('Editorial Checklist', 'editorial-workflow-manager'),
      ),
      el(
        PluginSidebar,
        {
          name: 'ediworman-checklist-sidebar',
          title: __('Editorial Checklist', 'editorial-workflow-manager'),
          icon: 'yes-alt',
          className: 'ediworman-checklist-sidebar',
        },
        el(SidebarContent, { checklist, meta, post, conflict, manualReview }),
      ),
      !conflict && el(ChecklistStatusInfo, { checklist }),
      !conflict && el(ChecklistPrePublishPanel, { checklist, post }),
    );
  };

  registerPlugin('ediworman-checklist-plugin', {
    render: EditorialChecklistPlugin,
  });
})();
