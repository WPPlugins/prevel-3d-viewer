/*!
 * Prevel 3D Viewer - frontend viewer.
 * Plain JavaScript on top of the bundled Three.js (no jQuery). The library is in
 * window.PR3D_THREE, built from the npm package; see assets/vendor/three/src/build.mjs.
 *
 * Public API for add-ons:
 *   window.PR3D.Viewer               the viewer class
 *   window.PR3D.get(element)         the viewer of a container, or null
 *   viewer.setModel(url, format)     swap the model in place
 * Events (bubble from the container):
 *   pr3d:ready         detail.viewer  scene is set up
 *   pr3d:model-loaded  detail.viewer, detail.url
 *   pr3d:error         detail.viewer, detail.message
 *
 * @package Prevel3DViewer
 */

(function () {
	'use strict';

	var data = window.pr3dViewerData || {};
	var strings = data.strings || {};
	var dracoLoader = null;
	var webgl = null;
	// Set once the library has loaded; the scripts may arrive in any order when a cache plugin delays them.
	var THREE;

	function text(key, fallback) {
		return strings[key] || fallback;
	}

	function waitFor(test, done, fail, timeout) {
		var waited = 0;
		var step = 100;
		(function check() {
			if (test()) {
				done();
				return;
			}
			waited += step;
			if (waited >= (timeout || 15000)) {
				fail();
				return;
			}
			setTimeout(check, step);
		})();
	}

	// Three.js draws with WebGL 2 only. Asked once per page; the test context is given back at once.
	function hasWebGL() {
		if (webgl === null) {
			try {
				var context = document.createElement('canvas').getContext('webgl2');
				webgl = !!context;
				var release = context && context.getExtension('WEBGL_lose_context');
				if (release) {
					release.loseContext();
				}
			} catch (e) {
				webgl = false;
			}
		}
		return webgl;
	}

	function libraryReady() {
		THREE = window.PR3D_THREE;
		return !!(THREE && THREE.OrbitControls);
	}

	function loaderReady(format) {
		switch (format) {
			case 'glb':
			case 'gltf':
				return typeof THREE.GLTFLoader !== 'undefined';
			case 'stl':
				return typeof THREE.STLLoader !== 'undefined';
			case 'obj':
				return typeof THREE.OBJLoader !== 'undefined';
			case 'fbx':
				return typeof THREE.FBXLoader !== 'undefined';
			default:
				return true;
		}
	}

	function vector(value, fallback) {
		var parts = (value || '').split(',');
		if (parts.length !== 3) {
			return fallback;
		}
		var v = new THREE.Vector3(parseFloat(parts[0]), parseFloat(parts[1]), parseFloat(parts[2]));
		return (isNaN(v.x) || isNaN(v.y) || isNaN(v.z)) ? fallback : v;
	}

	/**
	 * Settings colours (model, lights) are used as linear values, as in every earlier version.
	 * Three.js now reads a hex colour as sRGB, which would turn the same settings darker.
	 *
	 * @param {string} hex Hex colour.
	 */
	function linearColor(hex) {
		return new THREE.Color().setStyle(hex, THREE.LinearSRGBColorSpace);
	}

	/**
	 * Lights stored in a model file: keep the strength and the reach they had before
	 * Three.js switched to physical light units (r155).
	 *
	 * @param {THREE.Object3D} object Loaded model.
	 */
	function keepLights(object) {
		object.traverse(function (child) {
			if (child.isLight) {
				child.intensity *= Math.PI;
				if (child.decay !== undefined) {
					child.decay = 0;
				}
			}
		});
	}

	/**
	 * FBX colours: the FBX loader now treats them as sRGB. Most exporters write the numbers
	 * their own viewport uses, and earlier versions showed them unchanged; keep that.
	 *
	 * @param {THREE.Object3D} object Loaded model.
	 */
	function keepFbxColors(object) {
		var seen = [];
		var color = new THREE.Color();
		// Materials and geometries can be shared by several parts of the model.
		function once(item) {
			return item && seen.indexOf(item) === -1 && seen.push(item);
		}
		object.traverse(function (child) {
			if (child.isLight) {
				child.color.convertLinearToSRGB();
			}
			[].concat(child.material || []).filter(once).forEach(function (material) {
				['color', 'emissive', 'specular'].forEach(function (key) {
					if (material[key] && material[key].isColor) {
						material[key].convertLinearToSRGB();
					}
				});
			});
			var painted = child.geometry && child.geometry.getAttribute('color');
			if (once(painted)) {
				for (var i = 0; i < painted.count; i++) {
					color.fromBufferAttribute(painted, i).convertLinearToSRGB();
					painted.setXYZ(i, color.r, color.g, color.b);
				}
			}
		});
	}

	function formatOf(url) {
		return ((url || '').split('?')[0].split('#')[0].split('.').pop() || '').toLowerCase();
	}

	/**
	 * One viewer.
	 *
	 * @param {HTMLElement} container Viewer container.
	 */
	function Viewer(container) {
		var d = container.dataset;

		this.container = container;
		this.debug = d.debug === 'true';
		this.scene = null;
		this.camera = null;
		this.renderer = null;
		this.controls = null;
		this.model = null;
		this.modelRoot = null;
		this.shadowPlane = null;
		this.animationId = null;
		this.visible = true;
		this.isLoading = false;
		this.loadToken = 0;
		this.defaultCameraPosition = null;
		this.defaultControlsTarget = null;

		this.config = {
			modelUrl: d.modelUrl || '',
			format: (d.format || formatOf(d.modelUrl)).toLowerCase(),
			background: d.background || '#f8f9fa',
			autorotate: d.autorotate === 'true',
			autorotateSpeed: parseFloat(d.autorotateSpeed) || 2,
			zoom: d.zoom !== 'false',
			pan: d.pan !== 'false',
			defaultColor: d.defaultColor || '#4f5257',
			poster: d.poster || '',
			cameraPosition: d.cameraPosition || '',
			cameraTarget: d.cameraTarget || '',
			ambientIntensity: isNaN(parseFloat(d.ambientIntensity)) ? 0.75 : parseFloat(d.ambientIntensity),
			directionalIntensity: isNaN(parseFloat(d.directionalIntensity)) ? 0.7 : parseFloat(d.directionalIntensity),
			lightDirection: d.lightDirection || 'front-right-top',
			lightColor: d.lightColor || '#ffffff',
			groundShadow: d.groundShadow === 'true',
			shadowOpacity: isNaN(parseFloat(d.shadowOpacity)) ? 0.3 : parseFloat(d.shadowOpacity)
		};

		this.init();
	}

	Viewer.prototype.log = function () {
		if (this.debug && window.console) {
			window.console.log.apply(window.console, ['[PR3D]'].concat(Array.prototype.slice.call(arguments)));
		}
	};

	Viewer.prototype.emit = function (name, detail) {
		detail = detail || {};
		detail.viewer = this;
		var event;
		try {
			event = new CustomEvent(name, { bubbles: true, detail: detail });
		} catch (e) {
			event = document.createEvent('CustomEvent');
			event.initCustomEvent(name, true, false, detail);
		}
		this.container.dispatchEvent(event);
	};

	Viewer.prototype.init = function () {
		var self = this;

		if (!this.config.modelUrl) {
			this.showError(text('noUrl', 'No 3D model is set.'));
			return;
		}
		if (!hasWebGL()) {
			this.container.classList.add('pr3d-no-webgl');
			this.showError(text('noWebgl', 'Your browser cannot show 3D content (it needs WebGL 2).'));
			return;
		}
		if (this.config.poster) {
			var overlay = this.container.querySelector('.pr3d-loading-overlay');
			if (overlay) {
				overlay.style.display = 'none';
			}
		}

		waitFor(
			libraryReady,
			function () {
				try {
					self.setupScene();
					self.setupLighting();
					self.setupObservers();
					self.setupEvents();
					self.animate();
					self.emit('pr3d:ready');
					self.load(self.config.modelUrl, self.config.format);
				} catch (e) {
					self.log(e);
					self.showError(text('error', 'The 3D model could not be loaded.'));
				}
			},
			function () {
				self.showError(text('timeout', 'The 3D viewer did not start. Please reload the page.'));
			}
		);
	};

	Viewer.prototype.size = function () {
		var box = this.container.querySelector('.pr3d-canvas-container');
		return {
			box: box,
			width: (box && box.clientWidth) || this.container.clientWidth || 1,
			height: (box && box.clientHeight) || this.container.clientHeight || 1
		};
	};

	Viewer.prototype.setupScene = function () {
		var s = this.size();

		this.scene = new THREE.Scene();
		this.scene.background = new THREE.Color(this.config.background);

		this.camera = new THREE.PerspectiveCamera(75, s.width / s.height, 0.01, 1000);
		this.camera.position.set(0, 0, 3.75);
		this.scene.add(this.camera);

		this.renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
		this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
		this.renderer.setSize(s.width, s.height, false);
		this.renderer.outputColorSpace = THREE.SRGBColorSpace;
		this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
		this.renderer.toneMappingExposure = 1.0;
		s.box.appendChild(this.renderer.domElement);

		this.controls = new THREE.OrbitControls(this.camera, this.renderer.domElement);
		this.controls.enableDamping = true;
		this.controls.dampingFactor = 0.05;
		this.controls.enableZoom = this.config.zoom;
		this.controls.enablePan = this.config.pan;
		this.controls.autoRotate = this.config.autorotate;
		this.controls.autoRotateSpeed = this.config.autorotateSpeed;
		// "Until the visitor touches them": the first drag, pinch or wheel stops the turning for good.
		var controls = this.controls;
		if (controls.autoRotate) {
			controls.addEventListener('start', function () {
				controls.autoRotate = false;
			});
		}
		this.controls.touches = { ONE: THREE.TOUCH.ROTATE, TWO: THREE.TOUCH.DOLLY_PAN };
	};

	Viewer.prototype.lightPositions = function (direction) {
		var presets = {
			'front-right-top': { key: [2, 3, 4], fill: [-3, 2, -2], back: [0, 2, -4] },
			'front-left-top': { key: [-2, 3, 4], fill: [3, 2, -2], back: [0, 2, -4] },
			'top': { key: [0, 4, 1], fill: [-2, 1, -2], back: [2, 1, -3] },
			'front': { key: [0, 2, 4], fill: [-3, 2, -1], back: [0, 2, -4] },
			'left': { key: [-4, 2, 0], fill: [2, 2, -2], back: [3, 2, 0] },
			'right': { key: [4, 2, 0], fill: [-2, 2, -2], back: [-3, 2, 0] },
			'back': { key: [0, 2, -4], fill: [-2, 2, 3], back: [0, 2, 4] },
			'bottom': { key: [0, -3, 2], fill: [-2, -1, -2], back: [2, -1, -2] }
		};
		return presets[direction] || presets['front-right-top'];
	};

	Viewer.prototype.setupLighting = function () {
		var color = linearColor(this.config.lightColor);
		// Since r155 Three.js uses physical light units; the settings scale (0 to 2) stays as it was.
		var ambient = this.config.ambientIntensity * Math.PI;
		var directional = this.config.directionalIntensity * Math.PI;
		var directions = this.config.lightDirection.split(',');
		var share = directional / directions.length;
		var firstKey = null;

		this.scene.add(new THREE.AmbientLight(color, ambient));

		var hemisphere = new THREE.HemisphereLight(color, linearColor('#cccccc'), ambient * 0.8);
		hemisphere.position.set(0, 20, 0);
		this.scene.add(hemisphere);

		for (var i = 0; i < directions.length; i++) {
			var p = this.lightPositions(directions[i].trim());
			var key = new THREE.DirectionalLight(color, share);
			key.position.set(p.key[0], p.key[1], p.key[2]);
			this.scene.add(key);
			if (!firstKey) {
				firstKey = key;
			}
			var fill = new THREE.DirectionalLight(color, share * 0.65);
			fill.position.set(p.fill[0], p.fill[1], p.fill[2]);
			this.scene.add(fill);
			var back = new THREE.DirectionalLight(color, share * 0.43);
			back.position.set(p.back[0], p.back[1], p.back[2]);
			this.scene.add(back);
		}

		var cameraLight = new THREE.DirectionalLight(color, directional * 0.57);
		cameraLight.position.set(0, 0, 1);
		this.camera.add(cameraLight);

		if (this.config.groundShadow && firstKey) {
			this.renderer.shadowMap.enabled = true;
			this.renderer.shadowMap.type = THREE.PCFShadowMap;
			firstKey.castShadow = true;
			firstKey.shadow.mapSize.set(1024, 1024);
			firstKey.shadow.camera.near = 0.1;
			firstKey.shadow.camera.far = 20;
			firstKey.shadow.camera.left = -5;
			firstKey.shadow.camera.right = 5;
			firstKey.shadow.camera.top = 5;
			firstKey.shadow.camera.bottom = -5;

			this.shadowPlane = new THREE.Mesh(
				new THREE.PlaneGeometry(10, 10),
				new THREE.ShadowMaterial({ opacity: this.config.shadowOpacity })
			);
			this.shadowPlane.rotation.x = -Math.PI / 2;
			this.shadowPlane.position.y = -1.5;
			this.shadowPlane.receiveShadow = true;
			this.scene.add(this.shadowPlane);
		}
	};

	Viewer.prototype.setupObservers = function () {
		var self = this;

		if (typeof ResizeObserver !== 'undefined') {
			this.resizeObserver = new ResizeObserver(function () {
				self.resize();
			});
			this.resizeObserver.observe(this.container);
		} else {
			window.addEventListener('resize', function () {
				self.resize();
			});
		}

		// Do not draw frames while the viewer is off screen.
		if (typeof IntersectionObserver !== 'undefined') {
			this.visibilityObserver = new IntersectionObserver(function (entries) {
				self.visible = entries[0].isIntersecting;
			});
			this.visibilityObserver.observe(this.container);
		}
	};

	Viewer.prototype.resize = function () {
		if (!this.renderer || !this.camera) {
			return;
		}
		var s = this.size();
		if (s.width < 2 || s.height < 2) {
			return;
		}
		this.camera.aspect = s.width / s.height;
		this.camera.updateProjectionMatrix();
		this.renderer.setSize(s.width, s.height, false);
	};

	Viewer.prototype.setupEvents = function () {
		var self = this;
		var on = function (selector, handler) {
			var button = self.container.querySelector(selector);
			if (button) {
				button.addEventListener('click', handler);
			}
		};

		on('.pr3d-btn-zoom-in', function () {
			self.zoom(0.85);
		});
		on('.pr3d-btn-zoom-out', function () {
			self.zoom(1.15);
		});
		on('.pr3d-btn-reset', function () {
			self.resetView();
		});
		on('.pr3d-btn-fullscreen', function () {
			self.toggleFullscreen();
		});

		var onFullscreen = function () {
			var element = document.fullscreenElement || document.webkitFullscreenElement;
			self.container.classList.toggle('pr3d-fullscreen', element === self.container);
			setTimeout(function () {
				self.resize();
			}, 100);
		};
		document.addEventListener('fullscreenchange', onFullscreen);
		document.addEventListener('webkitfullscreenchange', onFullscreen);

		this.container.addEventListener('keydown', function (event) {
			if (event.key === '+' || event.key === '=') {
				self.zoom(0.85);
			} else if (event.key === '-') {
				self.zoom(1.15);
			} else if (event.key === 'r' || event.key === 'R') {
				self.resetView();
			}
		});
	};

	/**
	 * Load a model. Waits for the format's loader script first.
	 *
	 * @param {string} url    Model URL.
	 * @param {string} format Format key.
	 */
	Viewer.prototype.load = function (url, format) {
		var self = this;
		var token = ++this.loadToken;

		format = (format || formatOf(url)).toLowerCase();
		this.isLoading = true;
		this.showLoading();

		waitFor(
			function () {
				return loaderReady(format);
			},
			function () {
				if (token !== self.loadToken) {
					return;
				}
				self.runLoader(url, format, token);
			},
			function () {
				self.showError(text('error', 'The 3D model could not be loaded.'));
			}
		);
	};

	Viewer.prototype.runLoader = function (url, format, token) {
		var self = this;
		var progress = function (event) {
			self.onProgress(event);
		};
		var failed = function (error) {
			if (token === self.loadToken) {
				self.log('Load error', error);
				self.showError(text('error', 'The 3D model could not be loaded.'));
			}
		};
		var done = function (object) {
			if (token !== self.loadToken) {
				self.dispose(object);
				return;
			}
			self.place(object);
			self.isLoading = false;
			self.hideLoading();
			self.config.modelUrl = url;
			self.config.format = format;
			self.emit('pr3d:model-loaded', { url: url, format: format });
		};
		var plain = function () {
			return new THREE.MeshStandardMaterial({
				color: linearColor(self.config.defaultColor),
				metalness: 0.1,
				roughness: 0.5
			});
		};

		switch (format) {
			case 'glb':
			case 'gltf':
				var gltf = new THREE.GLTFLoader();
				if (typeof THREE.DRACOLoader !== 'undefined' && data.dracoPath) {
					if (!dracoLoader) {
						dracoLoader = new THREE.DRACOLoader();
						dracoLoader.setDecoderPath(data.dracoPath);
					}
					gltf.setDRACOLoader(dracoLoader);
				}
				gltf.load(url, function (result) {
					keepLights(result.scene);
					done(result.scene);
				}, progress, failed);
				break;

			case 'stl':
				new THREE.STLLoader().load(url, function (geometry) {
					geometry.computeVertexNormals();
					var mesh = new THREE.Mesh(geometry, plain());
					mesh.rotation.x = -Math.PI / 2;
					done(mesh);
				}, progress, failed);
				break;

			case 'obj':
				new THREE.OBJLoader().load(url, function (object) {
					var material = plain();
					object.traverse(function (child) {
						if (child.isMesh) {
							child.material = material;
						}
					});
					done(object);
				}, progress, failed);
				break;

			case 'fbx':
				new THREE.FBXLoader().load(url, function (object) {
					keepLights(object);
					keepFbxColors(object);
					done(object);
				}, progress, failed);
				break;

			default:
				this.showError(text('unsupported', 'This 3D file format is not supported.'));
		}
	};

	/**
	 * Scale the model so its longest side is 3 units, centre it, and set the camera.
	 *
	 * @param {THREE.Object3D} object Loaded model.
	 */
	Viewer.prototype.place = function (object) {
		this.removeModel();

		var box = new THREE.Box3().setFromObject(object);
		var size = box.getSize(new THREE.Vector3());
		var longest = Math.max(size.x, size.y, size.z);
		if (longest > 0 && isFinite(longest)) {
			object.scale.multiplyScalar(3 / longest);
		}
		object.updateMatrixWorld(true);

		var scaled = new THREE.Box3().setFromObject(object);
		var center = scaled.getCenter(new THREE.Vector3());
		object.position.sub(center);

		var root = new THREE.Group();
		root.add(object);
		this.scene.add(root);
		this.model = object;
		this.modelRoot = root;

		if (this.config.groundShadow) {
			object.traverse(function (child) {
				if (child.isMesh) {
					child.castShadow = true;
				}
			});
			if (this.shadowPlane) {
				this.shadowPlane.position.y = -(scaled.max.y - scaled.min.y) / 2 - 0.001;
			}
		}

		var position = vector(this.config.cameraPosition, new THREE.Vector3(0, 0, 3.75));
		var target = vector(this.config.cameraTarget, new THREE.Vector3(0, 0, 0));
		this.camera.position.copy(position);
		this.camera.lookAt(target);
		this.controls.target.copy(target);
		this.controls.update();
		this.defaultCameraPosition = position.clone();
		this.defaultControlsTarget = target.clone();
	};

	/**
	 * Replace the model with another file (used by add-ons).
	 *
	 * @param {string} url    Model URL.
	 * @param {string} format Format key; taken from the URL when empty.
	 */
	Viewer.prototype.setModel = function (url, format) {
		if (!url || !this.scene) {
			return;
		}
		this.hideError();
		this.load(url, format);
	};

	Viewer.prototype.removeModel = function () {
		if (this.modelRoot) {
			this.scene.remove(this.modelRoot);
			this.dispose(this.modelRoot);
		}
		this.model = null;
		this.modelRoot = null;
	};

	Viewer.prototype.dispose = function (object) {
		if (!object) {
			return;
		}
		object.traverse(function (child) {
			if (child.geometry) {
				child.geometry.dispose();
			}
			var materials = child.material ? (Array.isArray(child.material) ? child.material : [child.material]) : [];
			materials.forEach(function (material) {
				['map', 'normalMap', 'roughnessMap', 'metalnessMap', 'envMap', 'emissiveMap', 'aoMap'].forEach(function (key) {
					if (material[key]) {
						material[key].dispose();
					}
				});
				material.dispose();
			});
		});
	};

	Viewer.prototype.zoom = function (factor) {
		if (!this.camera || !this.controls) {
			return;
		}
		var offset = this.camera.position.clone().sub(this.controls.target).multiplyScalar(factor);
		this.camera.position.copy(this.controls.target).add(offset);
		this.controls.update();
	};

	Viewer.prototype.resetView = function () {
		if (!this.defaultCameraPosition) {
			return;
		}
		this.camera.position.copy(this.defaultCameraPosition);
		this.controls.target.copy(this.defaultControlsTarget);
		this.controls.update();
	};

	Viewer.prototype.toggleFullscreen = function () {
		var current = document.fullscreenElement || document.webkitFullscreenElement;
		if (current) {
			(document.exitFullscreen || document.webkitExitFullscreen).call(document);
			return;
		}
		var request = this.container.requestFullscreen || this.container.webkitRequestFullscreen;
		if (request) {
			request.call(this.container);
		}
	};

	Viewer.prototype.onProgress = function (event) {
		if (!event || !event.lengthComputable || !event.total) {
			return;
		}
		var percent = Math.round((event.loaded / event.total) * 100);
		var fill = this.container.querySelector('.pr3d-progress-fill');
		var label = this.container.querySelector('.pr3d-loading-text');
		if (fill) {
			fill.style.width = percent + '%';
		}
		if (label) {
			label.textContent = percent + '%';
		}
	};

	Viewer.prototype.showLoading = function () {
		var overlay = this.container.querySelector('.pr3d-loading-overlay');
		var fill = this.container.querySelector('.pr3d-progress-fill');
		if (fill) {
			fill.style.width = '0';
		}
		if (overlay && !(this.config.poster && !this.modelRoot)) {
			overlay.style.display = 'flex';
			overlay.style.opacity = '1';
			overlay.style.pointerEvents = '';
		}
	};

	Viewer.prototype.hideLoading = function () {
		var overlay = this.container.querySelector('.pr3d-loading-overlay');
		if (overlay) {
			overlay.style.opacity = '0';
			// The model can be dragged at once, not only after the fade.
			overlay.style.pointerEvents = 'none';
			setTimeout(function () {
				overlay.style.display = 'none';
			}, 300);
		}
		var poster = this.container.querySelector('.pr3d-poster');
		if (poster) {
			poster.classList.add('pr3d-poster-hidden');
			setTimeout(function () {
				poster.style.display = 'none';
			}, 400);
		}
	};

	Viewer.prototype.showError = function (message) {
		this.isLoading = false;
		var overlay = this.container.querySelector('.pr3d-loading-overlay');
		if (overlay) {
			overlay.style.display = 'none';
		}
		var box = this.container.querySelector('.pr3d-error-overlay');
		var label = this.container.querySelector('.pr3d-error-message');
		if (box && label) {
			label.textContent = message;
			box.hidden = false;
		}
		this.emit('pr3d:error', { message: message });
	};

	Viewer.prototype.hideError = function () {
		var box = this.container.querySelector('.pr3d-error-overlay');
		if (box) {
			box.hidden = true;
		}
	};

	Viewer.prototype.animate = function () {
		var self = this;
		this.animationId = window.requestAnimationFrame(function () {
			self.animate();
		});
		if (!this.visible || !this.renderer) {
			return;
		}
		this.controls.update();
		this.renderer.render(this.scene, this.camera);
	};

	Viewer.prototype.destroy = function () {
		if (this.animationId) {
			window.cancelAnimationFrame(this.animationId);
		}
		this.removeModel();
		if (this.controls) {
			this.controls.dispose();
		}
		if (this.renderer) {
			this.renderer.dispose();
			if (this.renderer.domElement.parentNode) {
				this.renderer.domElement.parentNode.removeChild(this.renderer.domElement);
			}
		}
		if (this.resizeObserver) {
			this.resizeObserver.disconnect();
		}
		if (this.visibilityObserver) {
			this.visibilityObserver.disconnect();
		}
		this.container.pr3dViewer = null;
		this.container.dataset.initialized = '';
		this.scene = this.camera = this.renderer = this.controls = null;
	};

	function start(container) {
		if (container.dataset.initialized === 'true') {
			return;
		}
		container.dataset.initialized = 'true';
		container.pr3dViewer = new Viewer(container);
	}

	function initViewers(root) {
		var containers = (root || document).querySelectorAll('.pr3d-viewer-container');
		var lazy = typeof IntersectionObserver !== 'undefined'
			? new IntersectionObserver(function (entries, observer) {
				entries.forEach(function (entry) {
					if (entry.isIntersecting) {
						observer.unobserve(entry.target);
						start(entry.target);
					}
				});
			}, { rootMargin: '200px' })
			: null;

		Array.prototype.forEach.call(containers, function (container) {
			if (container.dataset.initialized === 'true') {
				return;
			}
			if (container.dataset.lazy === 'true' && lazy) {
				lazy.observe(container);
			} else {
				start(container);
			}
		});
	}

	window.PR3D = {
		Viewer: Viewer,
		init: initViewers,
		get: function (element) {
			return (element && element.pr3dViewer) || null;
		}
	};
	// Older name, kept for code written against 1.x.
	window.PR3DViewer = Viewer;

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			initViewers();
		});
	} else {
		initViewers();
	}
})();
